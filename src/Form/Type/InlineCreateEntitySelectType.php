<?php

// src/Form/Type/InlineCreateEntitySelectType.php
namespace App\Form\Type;

use App\Classes\AddUser;
use App\Entity\Etablissement;
use App\Entity\User;
use App\Service\User\InlineUserCreator;
use App\Validator\Constraints\LdapEmailExists;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;

final class InlineCreateEntitySelectType extends AbstractType
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?AddUser $addUser = null,
        private readonly ?InlineUserCreator $inlineUserCreator = null,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isUser = is_a($options['class'], User::class, true);

        $entityOptions = [
            'class' => $options['class'],
            'choice_label' => $options['choice_label'],
            'placeholder' => $options['placeholder'],
            'required' => $options['required'],
            'query_builder' => $options['query_builder'], // callable|null (Doctrine attend callable(repo): QB)
        ];

        if ($options['autocomplete']) {
            $entityOptions['autocomplete'] = $options['autocomplete'];
        }

        $builder
            ->add('entity', EntityType::class, $entityOptions);

        if ($options['ldap_check']) {
            $builder->add('new', TextType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'placeholder' => $options['new_placeholder'],
                    'data-inline-create-target' => 'ldapCheckInput',
                ],
                'constraints' => [
                    new Email(),
                    new LdapEmailExists(skipExternalDomain: $isUser),
                ],
            ]);
        } else {
            $builder->add('new', TextType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'placeholder' => $options['new_placeholder'],
                    'data-inline-create-target' => 'newInput',
                ],
            ]);
        }

        if ($isUser) {
            $builder
                ->add('nom', TextType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => 'Nom',
                    'attr' => [
                        'placeholder' => 'Nom de l\'utilisateur',
                        'maxlength' => 50,
                        'data-inline-create-target' => 'nomInput',
                    ],
                    'constraints' => [
                        new Length(max: 50),
                    ],
                ])
                ->add('prenom', TextType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => 'Prénom',
                    'attr' => [
                        'placeholder' => 'Prénom de l\'utilisateur',
                        'maxlength' => 50,
                        'data-inline-create-target' => 'prenomInput',
                    ],
                    'constraints' => [
                        new Length(max: 50),
                    ],
                ])
                ->add('sendAccessEmail', CheckboxType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => 'Envoyer un accès par email (mot de passe temporaire)',
                    'attr' => [
                        'data-inline-create-target' => 'sendEmailInput',
                    ],
                ]);
        }

        $builder->addModelTransformer(new CallbackTransformer(
            function ($modelValue) {
                return ['entity' => $modelValue];
            },
            function ($submittedValue) {
                if (!is_array($submittedValue)) {
                    return null;
                }
                return $submittedValue['entity'] ?? null;
            }
        ));

        // Création/sélection au submit
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($options, $isUser) {
            $data = $event->getData();
            if (!is_array($data)) {
                return;
            }

            $newLabel = trim((string)($data['new'] ?? ''));
            if ($newLabel === '') {
                return;
            }

            if ($isUser && !filter_var($newLabel, \FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $scope = $options['scope'] ?? null;

            // 1) éviter doublons (optionnel)
            if (is_callable($options['find_existing'])) {
                $existing = ($options['find_existing'])($newLabel, $scope, $this->em);
                if ($existing) {
                    $data['entity'] = (string)$existing->getId();
                    $data['new'] = '';
                    if ($isUser) {
                        $data['nom'] = '';
                        $data['prenom'] = '';
                        unset($data['sendAccessEmail']);
                    }
                    $event->setData($data);
                    return;
                }
            }

            // 2) créer
            if (!is_callable($options['create'])) {
                throw new \LogicException('Option "create" must be a callable that returns the created entity.');
            }

            $extra = $isUser ? [
                'nom' => trim((string)($data['nom'] ?? '')),
                'prenom' => trim((string)($data['prenom'] ?? '')),
                'sendAccessEmail' => !empty($data['sendAccessEmail']),
            ] : [];

            $entity = ($options['create'])($newLabel, $scope, $this->em, $extra);
            if ($entity === null) {
                return;
            }

            if (!$this->em->contains($entity)) {
                $this->em->persist($entity);
            }
            $this->em->flush();

            // 3) injecter l'id dans la soumission => Symfony sélectionnera cet élément
            $data['entity'] = (string)$entity->getId();
            $data['new'] = '';
            if ($isUser) {
                $data['nom'] = '';
                $data['prenom'] = '';
                unset($data['sendAccessEmail']);
            }
            $event->setData($data);
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($isUser): void {
            $form = $event->getForm();
            $newForm = $form->get('new');
            $newLabel = trim((string)$newForm->getData());
            if ($newLabel === '') {
                return;
            }

            if ($form->get('entity')->getData() !== null) {
                return;
            }

            if ($isUser
                && $this->inlineUserCreator !== null
                && filter_var($newLabel, \FILTER_VALIDATE_EMAIL)
                && !$this->inlineUserCreator->isEstablishmentEmail($newLabel)
            ) {
                if (mb_strlen($newLabel, 'UTF-8') > 180 && $newForm->getErrors()->count() === 0) {
                    $newForm->addError(new FormError('L\'adresse email ne doit pas dépasser 180 caractères.'));
                }

                $nomForm = $form->get('nom');
                $prenomForm = $form->get('prenom');

                if (trim((string)$nomForm->getData()) === '' && $nomForm->getErrors()->count() === 0) {
                    $nomForm->addError(new FormError('Le nom est obligatoire pour créer un compte externe.'));
                }

                if (trim((string)$prenomForm->getData()) === '' && $prenomForm->getErrors()->count() === 0) {
                    $prenomForm->addError(new FormError('Le prénom est obligatoire pour créer un compte externe.'));
                }

                if ($newForm->getErrors()->count() === 0
                    && $nomForm->getErrors()->count() === 0
                    && $prenomForm->getErrors()->count() === 0
                ) {
                    $newForm->addError(new FormError('Impossible de créer le compte utilisateur externe.'));
                }

                return;
            }

            if ($newForm->getErrors()->count() === 0) {
                $newForm->addError(new FormError('Impossible de créer l\'utilisateur à partir de l\'adresse saisie.'));
            }
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $isUser = is_a($options['class'], User::class, true);
        $view->vars['is_user_inline'] = $isUser;
        $view->vars['establishment_domain'] = $isUser
            ? ($this->inlineUserCreator?->getEstablishmentDomain() ?? Etablissement::DEFAULT_DOMAINE)
            : null;

        $newVal = trim((string)($view->children['new']->vars['value'] ?? ''));
        $view->vars['is_external_email'] = $isUser
            && $newVal !== ''
            && filter_var($newVal, \FILTER_VALIDATE_EMAIL) !== false
            && $this->inlineUserCreator !== null
            && !$this->inlineUserCreator->isEstablishmentEmail($newVal);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['class']);
        $resolver->setDefaults([
            'choice_label' => 'id',
            'placeholder' => 'Choisir…',
            'required' => false,
            'ldap_check' => false,
            'create' => null,
            // texte de l’input
            'new_placeholder' => 'Nom du nouveau…',
            'scope' => null,
            'query_builder' => null,
            'find_existing' => null,
            'label' => false,
            'autocomplete' => true,
        ]);

        $resolver->setAllowedTypes('class', 'string');
        $resolver->setAllowedTypes('ldap_check', ['boolean']);
        $resolver->setAllowedTypes('choice_label', ['string', 'callable']);
        $resolver->setAllowedTypes('query_builder', ['null', 'callable']);
        $resolver->setAllowedTypes('create', ['null', 'callable']);
        $resolver->setAllowedTypes('find_existing', ['null', 'callable']);
        $resolver->setAllowedTypes('autocomplete', ['bool', 'string']);

        $resolver->setNormalizer('choice_label', static function (Options $options, mixed $value): string|callable {
            if ($value === 'id' && is_a($options['class'], User::class, true)) {
                return 'display';
            }
            return $value;
        });

        $resolver->setNormalizer('placeholder', static function (Options $options, mixed $value): string {
            if ($value === 'Choisir…' && is_a($options['class'], User::class, true)) {
                return 'Choisir dans la liste ou choisir "+ Créer nouveau" pour ajouter un utilisateur';
            }
            return $value;
        });

        $resolver->setNormalizer('ldap_check', static function (Options $options, mixed $value): bool {
            if ($value === false && is_a($options['class'], User::class, true)) {
                return true;
            }
            return $value;
        });

        $resolver->setNormalizer('new_placeholder', static function (Options $options, mixed $value): string {
            if ($value === 'Nom du nouveau…' && is_a($options['class'], User::class, true)) {
                return 'Email de l\'utilisateur…';
            }
            return $value;
        });

        $resolver->setNormalizer('query_builder', static function (Options $options, mixed $value): ?callable {
            if ($value === null && is_a($options['class'], User::class, true)) {
                return static fn (EntityRepository $er) => $er->createQueryBuilder('u')
                    ->orderBy('u.nom', 'ASC')
                    ->addOrderBy('u.prenom', 'ASC');
            }
            return $value;
        });

        $resolver->setNormalizer('find_existing', static function (Options $options, mixed $value): ?callable {
            if ($value === null && is_a($options['class'], User::class, true)) {
                return static fn (string $label, $scope, EntityManagerInterface $em) => $em->getRepository(User::class)->createQueryBuilder('t')
                    ->andWhere('LOWER(t.email) = LOWER(:l) OR LOWER(t.username) = LOWER(:l)')
                    ->setParameter('l', $label)
                    ->setMaxResults(1)
                    ->getQuery()
                    ->getOneOrNullResult();
            }
            return $value;
        });

        $resolver->setNormalizer('create', function (Options $options, mixed $value): ?callable {
            if ($value === null && is_a($options['class'], User::class, true)) {
                return function (string $label, $scope = null, ?EntityManagerInterface $em = null, array $extra = []): ?User {
                    if (!filter_var($label, \FILTER_VALIDATE_EMAIL)) {
                        return null;
                    }

                    if ($this->inlineUserCreator !== null && !$this->inlineUserCreator->isEstablishmentEmail($label)) {
                        $nom = trim((string)($extra['nom'] ?? ''));
                        $prenom = trim((string)($extra['prenom'] ?? ''));
                        $sendAccessEmail = (bool)($extra['sendAccessEmail'] ?? false);

                        if ($nom === ''
                            || $prenom === ''
                            || mb_strlen($nom, 'UTF-8') > 50
                            || mb_strlen($prenom, 'UTF-8') > 50
                            || mb_strlen($label, 'UTF-8') > 180
                        ) {
                            return null;
                        }

                        return $this->inlineUserCreator->createExternalUser($label, $nom, $prenom, $sendAccessEmail);
                    }

                    if ($this->addUser !== null) {
                        return $this->addUser->addUser($label);
                    }

                    return null;
                };
            }
            return $value;
        });
    }

    public function getBlockPrefix(): string
    {
        return 'inline_create_entity_select';
    }
}
