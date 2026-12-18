<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array<string, mixed>>
 */
class RoomDocumentUploadType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(
                'files',
                FileType::class,
                [
                    'label'              => 'label.roomDocumentsFiles',
                    'translation_domain' => 'form',
                    'multiple'           => true,
                    'required'           => false,
                    'attr'               => [
                        'accept'   => 'application/pdf',
                        'multiple' => 'multiple',
                    ],
                ]
            )
            ->add(
                'submit',
                SubmitType::class,
                [
                    'label'              => 'button.roomDocumentsUpload',
                    'translation_domain' => 'form',
                ]
            )
            ->add(
                'submitAndNotify',
                SubmitType::class,
                [
                    'label'              => 'button.roomDocumentsUploadAndNotify',
                    'translation_domain' => 'form',
                ]
            );
    }
}
