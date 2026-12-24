<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class EditorTest extends WebTestCase
{
    /** CKEditor 4.23 and newer doesn't load without a paid licence, and the bundle installs the newest version by default */
    public function testInstalledEditorIsTheLastOpenSourceVersion(): void
    {
        $file = dirname(__DIR__, 2) . '/vendor/friendsofsymfony/ckeditor-bundle/src/Resources/public/ckeditor.js';

        // only the version, so a failure doesn't print the whole minified file
        preg_match('/version:"([^"]+)"/', (string) file_get_contents($file), $matches);

        $this->assertSame('4.22.1', $matches[1] ?? null);
    }

    public function testEditorConfig(): void
    {
        $client = static::createClient();
        $admin = static::getContainer()->get(UserRepository::class)->findOneByEmail('john.doe@example.com');
        $this->assertNotNull($admin);
        $client->loginUser($admin);

        $client->request('GET', '/pozvanky/2010/pridat-novu/2010-01-09/add');

        $this->assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('"versionCheck":false', $content);
        $this->assertStringContainsString('"removePlugins":"exportpdf"', $content);
    }
}
