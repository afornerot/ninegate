<?php

namespace App\Form;

use App\Entity\VaultFolder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class VaultFolderType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $vault = $options['vault'];
        $excludeIds = $options['excludeIds'] ?? [];

        $choices = $vault ? $vault->getFolders()->filter(fn (VaultFolder $folder) => !in_array($folder->getId(), $excludeIds, true))->toArray() : [];

        $builder
            ->add('title', TextType::class, [
                'label' => 'Nom du dossier',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('parent', EntityType::class, [
                'label' => 'Dossier parent',
                'class' => VaultFolder::class,
                'required' => false,
                'placeholder' => 'Racine du coffre',
                'choices' => $choices,
                'choice_label' => fn (VaultFolder $folder) => $folder->getFullPath(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('sortOrder', IntegerType::class, [
                'label' => 'Ordre',
                'required' => false,
                'attr' => ['class' => 'form-control', 'min' => 0],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VaultFolder::class,
            'vault' => null,
            'excludeIds' => [],
        ]);
    }
}
