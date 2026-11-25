<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;

abstract class DuskTestCase extends BaseTestCase
{
    #[BeforeClass]
    public static function prepare(): void
    {
        static::startChromeDriver(['--port=9515']);
    }

    public function createApplication(): Application
    {
        $app = require __DIR__ . '/../bootstrap/app.php';
        $storagePath = __DIR__ . '/../storage/testing-dusk';

        foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'logs'] as $directory) {
            $path = $storagePath . '/' . $directory;
            if (!is_dir($path)) {
                mkdir($path, 0777, true);
            }
        }

        $app->useStoragePath($storagePath);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions())->addArguments([
            '--window-size=1440,1000',
            '--disable-gpu',
            '--headless=new',
            '--no-sandbox',
        ]);

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL', 'http://localhost:9515'),
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options)
        );
    }
}
