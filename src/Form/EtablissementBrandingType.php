<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Service\Export\ExportBranding;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Regex;

class EtablissementBrandingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('sigle', TextType::class, [
                'label' => 'Sigle / Nom court',
                'required' => false,
                'help' => "Ex. : URCA. Utilisé dans les bandeaux, pieds de page et en-têtes d'impression des exports PDF et Excel.",
                'attr' => [
                    'maxlength' => 50,
                    'placeholder' => ExportBranding::INSTITUTION_SHORT,
                ],
            ])
            ->add('logoFile', FileType::class, [
                'label' => "Logo de l'établissement",
                'mapped' => false,
                'required' => false,
                'help' => "Formats PNG ou JPG (5 Mo max). Placé en tête de tous les exports PDF et Excel.",
                'constraints' => [
                    new File(
                        maxSize: '5M',
                        mimeTypes: ['image/png', 'image/jpeg'],
                        mimeTypesMessage: 'Veuillez téléverser une image PNG ou JPG valide.',
                    ),
                ],
            ])
            ->add('removeLogo', CheckboxType::class, [
                'label' => 'Supprimer le logo personnalisé et revenir au logo par défaut',
                'mapped' => false,
                'required' => false,
            ])
            ->add('couleurPrimaire', TextType::class, [
                'label' => 'Couleur principale (titres, en-têtes, bandeaux)',
                'required' => false,
                'help' => 'Code hexadécimal #RRGGBB. Laisser vide pour utiliser la couleur par défaut (' . ExportBranding::COLOR_INDIGO_DARK . ').',
                'attr' => [
                    'maxlength' => 7,
                    'placeholder' => ExportBranding::COLOR_INDIGO_DARK,
                ],
                'constraints' => [
                    new Regex(
                        pattern: '/^#[0-9A-Fa-f]{6}$/',
                        message: 'Veuillez saisir un code couleur hexadécimal valide (ex. : #1E1B4B).',
                    ),
                ],
            ])
            ->add('couleurAccent', TextType::class, [
                'label' => "Couleur d'accent (filets, badges, onglet À propos)",
                'required' => false,
                'help' => 'Code hexadécimal #RRGGBB. Laisser vide pour utiliser la couleur par défaut (' . ExportBranding::COLOR_COPPER . ').',
                'attr' => [
                    'maxlength' => 7,
                    'placeholder' => ExportBranding::COLOR_COPPER,
                ],
                'constraints' => [
                    new Regex(
                        pattern: '/^#[0-9A-Fa-f]{6}$/',
                        message: 'Veuillez saisir un code couleur hexadécimal valide (ex. : #CC6600).',
                    ),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Etablissement::class,
            'translation_domain' => 'form',
        ]);
    }
}
