<?php

namespace App\Form;

use App\Entity\EmailTemplate;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EmailTemplateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, array<string, string>> $workflows */
        $workflows = $options['template_workflows'];

        $builder
            ->add('workflow', ChoiceType::class, [
                'choices' => $workflows,
                'placeholder' => '— choisir une clé —',
                'required' => true,
                'autocomplete' => true,
                'label' => 'Clé fonctionnelle',
            ])
            ->add('isActive', CheckboxType::class, [
                'required' => false,
                'label' => 'Modèle actif (remplace le modèle par défaut)',
                'help' => 'Décochez pour mettre ce modèle en brouillon sans le supprimer.',
            ])
            ->add('useBaseLayout', CheckboxType::class, [
                'required' => false,
                'label' => 'Inclure l\'habillage et la signature ORéOF',
                'help' => 'Ajoute automatiquement la mise en forme standard et la signature ORéOF.',
                'attr' => ['data-email-template-target' => 'useBaseLayout'],
            ])
            ->add('subject', TextType::class, [
                'label' => 'Sujet par défaut',
                'attr' => [
                    'data-email-template-target' => 'subject',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ])
            ->add('subjectParcours', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Variante sujet — formation avec parcours',
                'help' => 'Optionnel. Utilisé si la formation comporte plusieurs parcours.',
                'attr' => [
                    'placeholder' => 'Ex : [ORéOF] {{ parcours.libelle }} — {{ formation.display }}',
                    'data-email-template-target' => 'subjectParcours',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ])
            ->add('subjectParcoursDefaut', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Variante sujet — parcours par défaut / sans parcours',
                'help' => 'Optionnel. Utilisé si la formation n\'a pas de parcours distincts.',
                'attr' => [
                    'placeholder' => 'Ex : [ORéOF] {{ formation.display }}',
                    'data-email-template-target' => 'subjectParcoursDefaut',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ])
            ->add('bodyHtml', TextareaType::class, [
                'label' => 'Corps HTML (Twig autorisé)',
                'attr' => [
                    'rows' => 16,
                    'data-email-template-target' => 'bodyHtml',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ])
            ->add('bodyText', TextareaType::class, [
                'required' => false,
                'label' => 'Texte brut (optionnel)',
                'help' => 'Laissé vide, une version texte brut est générée automatiquement depuis le HTML.',
                'attr' => [
                    'rows' => 6,
                    'data-email-template-target' => 'bodyText',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ])
            ->add('inAppTitle', TextType::class, [
                'required' => false,
                'label' => 'Titre notification in-app (optionnel)',
                'help' => 'Laissez vide pour conserver le titre système par défaut.',
                'attr' => [
                    'data-email-template-target' => 'inAppTitle',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ])
            ->add('inAppBody', TextareaType::class, [
                'required' => false,
                'label' => 'Texte notification in-app (optionnel)',
                'help' => 'Laissez vide pour conserver le résumé système par défaut.',
                'attr' => [
                    'rows' => 3,
                    'data-email-template-target' => 'inAppBody',
                    'data-action' => 'focus->email-template#rememberActiveField',
                ],
            ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $data = $event->getData();
            if (!$data instanceof EmailTemplate) {
                return;
            }
            $subjects = $data->getSubjects();
            $form = $event->getForm();
            $form->get('subjectParcours')->setData(is_string($subjects['parcours'] ?? null) ? $subjects['parcours'] : null);
            $form->get('subjectParcoursDefaut')->setData(is_string($subjects['parcours_par_defaut'] ?? null) ? $subjects['parcours_par_defaut'] : null);
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (!$data instanceof EmailTemplate) {
                return;
            }

            $form = $event->getForm();
            $subjects = $data->getSubjects();

            $parcours = $form->get('subjectParcours')->getData();
            if (is_string($parcours) && trim($parcours) !== '') {
                $subjects['parcours'] = trim($parcours);
            } else {
                unset($subjects['parcours']);
            }

            $parcoursDefaut = $form->get('subjectParcoursDefaut')->getData();
            if (is_string($parcoursDefaut) && trim($parcoursDefaut) !== '') {
                $subjects['parcours_par_defaut'] = trim($parcoursDefaut);
            } else {
                unset($subjects['parcours_par_defaut']);
            }

            $data->setSubjects($subjects);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EmailTemplate::class,
            'template_workflows' => [], // contrôle fourni par le contrôleur
        ]);
        $resolver->setAllowedTypes('template_workflows', 'array');
    }
}
