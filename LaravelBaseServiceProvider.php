<?php

namespace TntSoft\LaravelBase;

use Illuminate\Contracts\Support\DeferrableProvider;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;


class LaravelBaseServiceProvider extends PackageServiceProvider implements DeferrableProvider
{
	public function configurePackage(Package $package): void
	{
		$package
			->name('laravel-base')
			//->hasConfigFile('laravel-base')
			->hasCommands([
			]);

		// publish the import templates separately
		//$this->publishes([
		//	__DIR__.'/../templates' => storage_path('app/private/templates'),
		//], 'countries-currencies-templates');
	}

	public function packageRegistered()
	{
		parent::packageRegistered();
	}
}
