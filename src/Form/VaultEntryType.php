<?php

namespace App\Form;

use App\Entity\VaultEntry;
use App\Entity\VaultFolder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class VaultEntryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('folder', EntityType::class, [
                'label' => 'Dossier',
                'class' => VaultFolder::class,
                'required' => false,
                'placeholder' => 'Racine du coffre',
                'choices' => $options['folders'],
                'choice_label' => fn (VaultFolder $folder) => $folder->getFullPath(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('login', TextType::class, [
                'label' => 'Identifiant',
                'required' => false,
                'attr' => ['class' => 'form-control', 'autocomplete' => 'off'],
            ])
            ->add('password', PasswordType::class, [
                'label' => 'Mot de passe',
                'mapped' => false,
                'required' => false,
                'attr' => ['class' => 'form-control', 'autocomplete' => 'new-password'],
                'help' => 'Laisser vide pour conserver le mot de passe actuel.',
            ])
            ->add('url', TextType::class, [
                'label' => 'URL',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 4],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VaultEntry::class,
            'folders' => [],
        ]);
    }
}
