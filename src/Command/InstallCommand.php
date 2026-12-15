<?php
declare(strict_types=1);

namespace Croute\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Croute\CroutePlugin;
use Croute\Install\InstallTrait;
use RuntimeException;
use Throwable;

/**
 * `bin/cake croute install`: the editor's address and routing prefix and
 * the languages of menu titles (written to the app's config/croute.php),
 * the tables and a first menu. Safe to run again.
 */
class InstallCommand extends Command
{
    use InstallTrait;

    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'croute install';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Set up Croute: editor address, routing prefix, languages, tables and a first menu.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription([
                static::getDescription(),
                '',
                'Asks for each setting; options answer the questions, --yes keeps the current values.',
                'The settings go to config/croute.php of your app; config/app.php still wins over them.',
            ])
            ->addOption('path', ['help' => 'Address of the menu editor, e.g. /admin/croute; false: no routes'])
            ->addOption('prefix', ['help' => 'Routing prefix of the editor, e.g. Manage or Admin'])
            ->addOption('locales', [
                'help' => 'Languages of menu titles, e.g. de_DE,en_US; empty: the app\'s language only',
            ])
            ->addOption('menu', ['help' => 'Handle of a first menu, created when there is none yet; false: none'])
            ->addOption('connection', [
                'help' => 'Database connection',
                'default' => (string)Configure::read('Croute.connection', 'default'),
            ])
            ->addOption('skip-migrations', ['boolean' => true, 'help' => 'Do not run the migrations'])
            ->addOption('yes', ['short' => 'y', 'boolean' => true, 'help' => 'Ask nothing: options or current values']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $io->out('<info>1. Settings</info>');
        try {
            $locales = $this->askText(
                $args,
                $io,
                'locales',
                'Languages of menu titles, comma separated (empty: the app\'s language only)',
                implode(',', array_filter((array)Configure::read('Croute.locales', []), 'is_string')),
            );
            $locales = array_values(array_filter(array_map('trim', explode(',', $locales))));
            foreach ($locales as $locale) {
                if (!preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale)) {
                    throw new RuntimeException(sprintf('Not a locale: %s (e.g. de_DE)', $locale));
                }
            }
            $settings = [
                'locales' => $locales,
                'editor' => [
                    'path' => $this->askPath(
                        $args,
                        $io,
                        'path',
                        'Address of the menu editor',
                        Configure::read('Croute.editor.path') ?? CroutePlugin::path(),
                    ),
                    'prefix' => $this->askPrefix(
                        $args,
                        $io,
                        'prefix',
                        'Routing prefix of the editor',
                        CroutePlugin::prefix(),
                    ),
                ],
            ];
            $this->saveSettings($settings, $io);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());

            return static::CODE_ERROR;
        }
        CroutePlugin::announcePrefix();

        $io->out('<info>2. Tables</info>');
        if (!$this->migrate($args, $io)) {
            $io->error('Croute is not fully set up; see the messages above.');

            return static::CODE_ERROR;
        }

        $io->out('<info>3. Menus</info>');
        if (!$this->firstMenu($args, $io)) {
            return static::CODE_ERROR;
        }

        $path = CroutePlugin::path();
        $io->success('Croute is set up.' . ($path !== null ? sprintf(' Menu editor: %s', $path) : ''));

        return static::CODE_SUCCESS;
    }

    /**
     * A first, empty menu when there is none.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return bool
     */
    protected function firstMenu(Arguments $args, ConsoleIo $io): bool
    {
        try {
            $menus = $this->fetchTable('Croute.Menus');
            $count = $menus->find()->count();
            if ($count > 0) {
                $io->out(sprintf('%d menu(s) exist.', $count));

                return true;
            }
            $handle = $this->askText($args, $io, 'menu', 'Handle of a first menu (false: none)', 'main');
            if ($handle === '' || in_array(strtolower($handle), ['false', 'no', 'none', '-'], true)) {
                $io->out('No menu created.');

                return true;
            }
            $menu = $menus->newEntity(['handle' => $handle, 'name' => ucfirst($handle)]);
            if (!$menus->save($menu)) {
                foreach ($menu->getErrors() as $field => $errors) {
                    foreach ($errors as $message) {
                        $io->error(sprintf('%s: %s', $field, is_string($message) ? $message : json_encode($message)));
                    }
                }

                return false;
            }
            $io->out(sprintf('Menu "%s" created. In templates: $this->Croute->render(\'%s\')', $handle, $handle));
        } catch (Throwable $e) {
            $io->error('Cannot read the menus: ' . $e->getMessage());

            return false;
        }

        return true;
    }
}
