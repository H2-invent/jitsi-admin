<?php

/**
 * Created by PhpStorm.
 * User: Emanuel
 * Date: 17.09.2019
 * Time: 20:29
 */

namespace App\Form\Type;

use App\Entity\AuditTomAbteilung;
use App\Entity\Server;
use App\Entity\Tag;
use App\Service\Transcription\TranscriptionProvider;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;

/**
 * @extends AbstractType<Server>
 */
class EnterpriseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('smtpHost', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverSmtpHostName', 'translation_domain' => 'form'])
            ->add('smtpPort', NumberType::class, ['required' => false, 'constraints' => [new Range(['min' => 0, 'max' => 65535])], 'label' => 'label.serverSmtpHostPort', 'translation_domain' => 'form'])
            ->add(
                'smtpEncryption',
                ChoiceType::class,
                [
                    'required'           => false,
                    'label'              => 'label.serverSmtpEncryption',
                    'translation_domain' => 'form',
                    'choices'            =>
                        ['choice.tls' => 'tls', 'choice.ssl' => 'ssl', 'choice.none' => null]
                ]
            )
            ->add('smtpUsername', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverSmtpUsername', 'translation_domain' => 'form'])
            ->add('smtpPassword', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverSmtpPassword', 'translation_domain' => 'form'])
            ->add('smtpEmail', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverSmtpSenderEmail', 'translation_domain' => 'form'])
            ->add('smtpSenderName', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverSmtpSenderName', 'translation_domain' => 'form'])
            ->add('logoUrl', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverLintLogo', 'translation_domain' => 'form'])
            ->add('privacyPolicy', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverPrivacyPolicy', 'translation_domain' => 'form'])
            ->add('serverEmailHeader', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.serverEmailHeader', 'translation_domain' => 'form'])
            ->add('serverEmailBody', TextareaType::class, ['required' => false, 'constraints' => [new Length(['max' => 65535])], 'label' => 'label.serverEmailBody', 'translation_domain' => 'form'])
            ->add(
                'apiKey',
                TextType::class,
                ['required' => false, 'constraints' => [new Length(['max' => 255])], 'attr' => ['readonly' => 'readonly',], 'label' => 'label.apiKey', 'translation_domain' => 'form']
            )
            ->add(
                'showStaticBackgroundColor',
                CheckboxType::class,
                ['required' => false, 'label' => 'label.schowStaticBackgroundColor', 'translation_domain' => 'form']
            )
            ->add(
                'staticBackgroundColor',
                ColorType::class,
                ['html5' => true, 'required' => false, 'label' => 'label.staticBackgroundColor', 'translation_domain' => 'form']
            )
            ->add('serverBackgroundImage', ImageType::class, ['required' => false, 'label' => 'label.serverBackgroundImage', 'translation_domain' => 'form'])
            ->add(
                'jigasiApiUrl',
                TextType::class,
                ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.jigasiApiUrl', 'help' => 'help.jigasiApiUrl', 'translation_domain' => 'form']
            )
            ->add(
                'jigasiNumberUrl',
                TextType::class,
                ['required' => false, 'label' => 'label.jigasiNumberUrl', 'help' => 'help.jigasiNumberUrl', 'translation_domain' => 'form']
            )
            ->add(
                'jigasiProsodyDomain',
                TextType::class,
                ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.jigasiProsodyDomain', 'help' => 'help.jigasiProsodyDomain', 'translation_domain' => 'form']
            )
            ->add(
                'jitsiEventSyncUrl',
                TextType::class,
                ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.jitsiEventSyncUrl', 'help' => 'help.jitsiEventSyncUrl', 'translation_domain' => 'form']
            )
            ->add(
                'livekitMiddlewareUrl',
                TextType::class,
                ['required' => false, 'constraints' => [new Length(['max' => 512])], 'label' => 'label.livekitMiddlewareUrl', 'help' => 'help.livekitMiddlewareUrl', 'translation_domain' => 'form']
            )
            ->add('enableRecording', CheckboxType::class, ['required' => false, 'label' => 'label.enableRecording', 'translation_domain' => 'form'])
            ->add(
                'transcriptionProvider',
                EnumType::class,
                [
                    'class'              => TranscriptionProvider::class,
                    'choice_label'       => 'value',
                    'required'           => false,
                    'label'              => 'label.transcriptionProvider',
                    'translation_domain' => 'form'
                ]
            )
            ->add('apiKeyTranscription', TextType::class, ['required' => false, 'constraints' => [new Length(['max' => 255])], 'label' => 'label.apiKeyTranscription', 'translation_domain' => 'form'])
            ->add('enableTranscription', CheckboxType::class, ['required' => false, 'label' => 'label.enableTranscription', 'translation_domain' => 'form'])
            ->add('tag', EntityType::class, [
                'class'              => Tag::class,
                'query_builder'      => fn(EntityRepository $er): QueryBuilder
                    => $er->createQueryBuilder('t')
                    ->andWhere('t.disabled =:false')
                    ->setParameter(':false', false)
                    ->orderBy('t.title', SortDirection::Ascending),
                'choice_label'       => 'title',
                'multiple'           => true,
                'expanded'           => true,
                'translation_domain' => 'form',
                'required'           => false,
            ])
            ->add('submit', SubmitType::class, ['attr' => ['class' => 'btn btn-outline-primary'], 'label' => 'label.speichern', 'translation_domain' => 'form']
            );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
            ]
        );
    }
}
