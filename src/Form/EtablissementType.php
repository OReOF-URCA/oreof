<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Form/EtablissementType.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 26/01/2023 20:40
 */

namespace App\Form;

use App\Entity\Etablissement;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class EtablissementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle')
            ->add('sigle', TextType::class, [
                'label' => 'Sigle / Nom court',
                'required' => false,
                'help' => 'Ex. : URCA. Utilisé dans les bandeaux et en-têtes des exports PDF et Excel.',
                'attr' => ['maxlength' => 50],
            ])
            ->add('logoFile', FileType::class, [
                'label' => "Logo de l'établissement",
                'mapped' => false,
                'required' => false,
                'help' => "Formats PNG ou JPG. Utilisé dans les exports PDF et Excel (le logo par défaut est conservé si aucun fichier n'est téléversé).",
                'constraints' => [
                    new File(
                        maxSize: '5M',
                        mimeTypes: ['image/png', 'image/jpeg'],
                        mimeTypesMessage: 'Veuillez téléverser une image PNG ou JPG valide.',
                    ),
                ],
            ])
            ->add('adresse', AdresseType::class, [
                'label' => 'Adresse du siège de l\'établissement',
            ])
            ->add('numero_SIRET', TextType::class, [
                'label' => "Numéro SIRET",
                'required' => true,
                'attr' => ['maxlength' => 14, 'minlength' => 14]
            ])
            ->add('numero_activite', TextType::class, [
                'label' => "Numéro d'activité",
                'required' => true,
                'attr' => ['maxlength' => 11, 'minlength' => 11]
            ])
            ->add('emailCentral', EmailType::class, [
                'label' => "Email central/CFVU",
                'required' => false,
            ])
            ->add('emailOreof', EmailType::class, [
                'label' => "Email de contact ORéOF",
                'required' => false,
            ])
            ->add('domaine', TextType::class, [
                'label' => "Domaine email de l'établissement",
                'required' => false,
                'help' => "Ex. : @univ-reims.fr. Les adresses d'un autre domaine peuvent faire l'objet d'une création locale sans vérification LDAP.",
                'attr' => ['placeholder' => Etablissement::DEFAULT_DOMAINE, 'maxlength' => 120],
            ])
            ->add('etablissement_information', EtablissementInformationType::class, [
                'label' => "Informations diverses"
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Etablissement::class,
            'translation_domain' => 'form'
        ]);
    }
}
