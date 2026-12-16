<?php

namespace App\Tests\Unit\Form\Type;

use App\Entity\User;
use App\Form\Type\ThemeUploadType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\File;

class ThemeUploadTypeTest extends FormTypeTestCase
{
    public function testSubmitNonZipFileIsInvalid(): void
    {
        $form = $this->formFactory()->create(ThemeUploadType::class, new User(), ['csrf_protection' => false]);

        $path = tempnam(sys_get_temp_dir(), 'theme');
        file_put_contents($path, 'this is not a zip file');

        $form->submit(['theme' => new UploadedFile($path, 'theme.zip', 'application/zip', null, true)]);

        self::assertFalse($form->isValid());
        self::assertGreaterThan(0, count($form->get('theme')->getErrors(true)));
    }

    public function testSubmitZipFileIsValid(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is not available');
        }

        $path = tempnam(sys_get_temp_dir(), 'theme') . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('theme.json', '{}');
        $zip->close();

        $form = $this->formFactory()->create(ThemeUploadType::class, new User(), ['csrf_protection' => false]);
        $form->submit(['theme' => new UploadedFile($path, 'theme.zip', 'application/zip', null, true)]);

        self::assertTrue($form->isValid());
    }
}
