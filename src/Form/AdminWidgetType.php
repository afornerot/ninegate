<?php

namespace App\Form;

use App\Entity\Widget;
use App\Form\Type\ColorType;
use App\Form\Type\IconEntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AdminWidgetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['class' => 'form-control', 'rows' => 2],
            ])
            ->add('icon', IconEntityType::class)
            ->add('titleBgColor', ColorType::class, [
                'label' => 'Couleur de fond du titre',
                'required' => false,
            ])
            ->add('titleFontColor', ColorType::class, [
                'label' => 'Couleur de police du titre',
                'required' => false,
            ])
            ->add('bodyBgColor', ColorType::class, [
                'label' => 'Couleur de fond du corps',
                'required' => false,
            ])
            ->add('bodyFontColor', ColorType::class, [
                'label' => 'Couleur de police du corps',
                'required' => false,
            ])
            ->add('withBorder', CheckboxType::class, [
                'label' => 'Avec bordure',
                'required' => false,
            ])
            ->add('withTitle', CheckboxType::class, [
                'label' => 'Avec titre',
                'required' => false,
            ])
            ->add('height', IntegerType::class, [
                'label' => 'Hauteur (px)',
                'attr' => ['class' => 'form-control', 'min' => 0],
                'required' => false,
            ])
            ->add('hideIfEmpty', CheckboxType::class, [
                'label' => 'Masquer si vide',
                'required' => false,
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'Actif',
                'required' => false,
            ])
            ->add('selectable', CheckboxType::class, [
                'label' => 'Sélectionnable dans les pages',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Widget::class,
        ]);
    }
}
