# Dependency upgrade recommendation

On 2026-12-11 the lockfile contained Laravel 11.40.0, Livewire 3.5.19, Spatie Laravel Permission 6.21.0, Guzzle 7.9.2 and PHPUnit 11.5.3. Laravel 11 ended scheduled security support on 2026-03-12. `composer audit --locked --format=summary --no-interaction` found 101 advisories affecting 16 packages. `npm.cmd audit --audit-level=high` found 14 affected packages in the full asset dependency tree, including two critical entries. [Laravel support policy](https://laravel.com/php/docs/12.x/releases)

Schedule a separate upgrade from a clean baseline. Resolve advisories in directly used packages, move to a currently supported Laravel release and check the matching PHP, Livewire and Spatie constraints. Review asset-pipeline development advisories separately. Run the ERP regression, browser and migration gates before deployment. The HR branch keeps dependency locks unchanged.
