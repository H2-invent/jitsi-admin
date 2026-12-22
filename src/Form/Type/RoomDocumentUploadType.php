<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array<string, mixed>>
 */
class RoomDocumentUploadType extends AbstractType
{
    public const string INTENT_UPLOAD = 'upload';
    public const string INTENT_UPLOAD_AND_NOTIFY = 'uploadAndNotify';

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
            // The buttons carry the intent as their value. Dropzone copies every button
            // of the form into the request, so SubmitButton::isClicked() cannot tell them
            // apart; the submitted value can.
            ->add(
                'intent',
                HiddenType::class,
                [
                    'data' => self::INTENT_UPLOAD,
                ]
            )
            ->add(
                'submit',
                SubmitType::class,
                [
                    'label'              => 'button.roomDocumentsUpload',
                    'translation_domain' => 'form',
                    'attr'               => ['value' => self::INTENT_UPLOAD],
                ]
            )
            ->add(
                'submitAndNotify',
                SubmitType::class,
                [
                    'label'              => 'button.roomDocumentsUploadAndNotify',
                    'translation_domain' => 'form',
                    'attr'               => ['value' => self::INTENT_UPLOAD_AND_NOTIFY],
                ]
            );
    }
}
