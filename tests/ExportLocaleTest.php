<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Manager;
use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;

class ExportLocaleTest extends TestCase
{
    /** @var string */
    private $root;

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $this->root = sys_get_temp_dir().'/ltm_'.uniqid();
        mkdir($this->root.'/app/lang', 0777, true);
        $app->useLangPath($this->root.'/app/lang');
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function files(): array
    {
        $files = array_map(function ($file) {
            return str_replace('\\', '/', $file->getRelativePathname());
        }, (new Filesystem())->allFiles($this->root, true));
        sort($files);

        return $files;
    }

    private function store(string $locale, string $group): void
    {
        Translation::create(['locale' => $locale, 'group' => $group, 'key' => 'k', 'value' => $locale]);
    }

    public static function unsafeLocales(): array
    {
        return [['../composer'], ['../../above'], ['..'], ['.'], ['sub/en'], ['..\\composer'], ['.. ']];
    }

    public static function normalLocales(): array
    {
        return [['en'], ['pt_BR'], ['zh-Hant'], ['sr@latin'], ['de-CH-1996']];
    }

    /** @dataProvider unsafeLocales */
    #[DataProvider('unsafeLocales')]
    public function testUnsafeLocaleIsNotExported(string $locale): void
    {
        $this->store('en', Manager::JSON_GROUP);
        $this->store('en', 'messages');
        $this->store($locale, Manager::JSON_GROUP);
        $this->store($locale, 'messages');

        app(Manager::class)->exportAllTranslations();

        $this->assertSame(['app/lang/en.json', 'app/lang/en/messages.php'], $this->files());
    }

    /** @dataProvider unsafeLocales */
    #[DataProvider('unsafeLocales')]
    public function testUnsafeLocaleIsNotStored(string $locale): void
    {
        $this->withoutMiddleware()
            ->post('/translations/edit/_json', ['name' => $locale.'|k', 'value' => 'v'])
            ->assertStatus(422);

        $this->assertSame(0, Translation::count());
    }

    /** @dataProvider normalLocales */
    #[DataProvider('normalLocales')]
    public function testNormalLocaleIsStoredAndExported(string $locale): void
    {
        foreach ([Manager::JSON_GROUP, 'messages'] as $group) {
            $this->withoutMiddleware()
                ->post('/translations/edit/'.$group, ['name' => $locale.'|k', 'value' => 'v'])
                ->assertOk();
            $this->withoutMiddleware()->post('/translations/publish/'.$group)->assertOk();
        }

        $this->assertSame(['app/lang/'.$locale.'.json', 'app/lang/'.$locale.'/messages.php'], $this->files());
        $this->assertSame(['k' => 'v'], json_decode(file_get_contents($this->root.'/app/lang/'.$locale.'.json'), true));
    }
}
