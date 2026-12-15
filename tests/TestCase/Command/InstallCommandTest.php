<?php
declare(strict_types=1);

namespace Croute\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Croute\CroutePlugin;
use Croute\Install\AppConfigFile;

/**
 * `bin/cake croute install`.
 */
class InstallCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Croute.Menus',
        'plugin.Croute.Items',
        'plugin.Croute.ItemsTranslations',
    ];

    protected string $dir;

    public function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'croute-install' . DS;
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
        $this->clean();
        AppConfigFile::$directory = $this->dir;
        AppConfigFile::$appDirectory = $this->dir;
    }

    public function tearDown(): void
    {
        AppConfigFile::$directory = null;
        AppConfigFile::$appDirectory = null;
        $this->clean();
        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        parent::tearDown();
    }

    protected function clean(): void
    {
        if (is_file($this->dir . 'croute.php')) {
            unlink($this->dir . 'croute.php');
        }
    }

    public function testInstall(): void
    {
        $this->exec('croute install --yes --skip-migrations --prefix Admin --path /admin/menus --locales de_DE,en_US');

        $this->assertExitSuccess();
        $this->assertOutputContains('Menu "main" created.');
        $this->assertOutputContains('Croute is set up. Menu editor: /admin/menus');
        $this->assertSame('Admin', CroutePlugin::prefix());
        $this->assertSame('Admin', Configure::read('Croute.discovery.prefixes.Croute.Manage'));

        Configure::delete('Croute');
        CroutePlugin::loadConfig();
        $this->assertSame(['de_DE', 'en_US'], Configure::read('Croute.locales'));
        $this->assertSame('/admin/menus', Configure::read('Croute.editor.path'));
        $this->assertSame('Admin', Configure::read('Croute.editor.prefix'));

        $this->exec('croute install --skip-migrations', ['de_DE', '/admin/menus', 'Admin']);
        $this->assertExitSuccess();
        $this->assertOutputContains('1 menu(s) exist.');
        $this->assertSame(['de_DE'], Configure::read('Croute.locales'), 'a list replaces the old one');
    }

    public function testNoMenuAndInvalidLocale(): void
    {
        $this->exec('croute install --yes --skip-migrations --menu false');
        $this->assertExitSuccess();
        $this->assertOutputContains('No menu created.');
        $this->assertSame(0, $this->getTableLocator()->get('Croute.Menus')->find()->count());

        $this->exec('croute install --yes --skip-migrations --locales german');
        $this->assertExitError();
        $this->assertErrorContains('Not a locale: german');
    }
}
