<?php
declare(strict_types=1);

namespace Croute\Test\TestCase;

use Cake\TestSuite\Fixture\TestFixture;
use Cake\TestSuite\TestCase;
use Croute\Test\Fixture\ItemsFixture;
use Croute\Test\Fixture\ItemsTranslationsFixture;
use Croute\Test\Fixture\MenusFixture;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Apps use the fixtures of Croute in their own tests. A CakePHP 5 app
 * turns off fallback table classes when it boots, so every fixture must
 * find a real table class of the plugin.
 */
class FixturesTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<\Cake\TestSuite\Fixture\TestFixture>, 1: string}>
     */
    public static function fixtures(): array
    {
        return [
            'Items' => [ItemsFixture::class, 'croute_items'],
            'ItemsTranslations' => [ItemsTranslationsFixture::class, 'croute_items_translations'],
            'Menus' => [MenusFixture::class, 'croute_menus'],
        ];
    }

    /**
     * @param class-string<\Cake\TestSuite\Fixture\TestFixture> $class Fixture class
     * @param string $table Table name
     * @return void
     */
    #[DataProvider('fixtures')]
    public function testLoadsWithoutFallbackTableClasses(string $class, string $table): void
    {
        $this->getTableLocator()->allowFallbackClass(false);
        try {
            $fixture = new $class();
        } finally {
            $this->getTableLocator()->allowFallbackClass(true);
        }

        $this->assertInstanceOf(TestFixture::class, $fixture);
        $this->assertSame($table, $fixture->sourceName());
    }
}
