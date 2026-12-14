<?php

namespace Tests\Unit;

use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;

class LivewireAssetsTest extends TestCase
{
    public function test_published_scripts_match_the_installed_livewire_package(): void
    {
        $dist = InstalledVersions::getInstallPath('livewire/livewire').'/dist';
        $published = dirname(__DIR__, 2).'/public/vendor/livewire';

        $this->assertFileExists($dist.'/manifest.json');
        foreach (glob($dist.'/*') as $file) {
            if (is_file($file)) {
                $this->assertFileEquals($file, $published.'/'.basename($file),
                    'Republish Livewire assets with php artisan vendor:publish --tag=livewire:assets --force');
            }
        }
    }
}
