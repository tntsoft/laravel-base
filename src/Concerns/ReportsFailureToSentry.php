<?php

namespace TntSoft\LaravelBase\Concerns;

use Sentry\State\Scope;
use Throwable;

use function Sentry\configureScope;

trait ReportsFailureToSentry
{
	/**
	 * Handle a job failure.
	 */
	public function failed(Throwable $throwable): void
	{
		$this->configureSentryContext($throwable, [
			'exception' => $throwable->getMessage(),
			'exceptionTrace' => $throwable->getTrace(),
		]);
	}

	/**
	 * Compiles the package to be sent to Sentry
	 *
	 * @param Throwable $throwable
	 *
	 * @return array
	 */
	abstract public function packSentryData(Throwable $throwable): array;

	/**
	 * Configure sentry context
	 *
	 * @param Throwable $throwable
	 * @param array     $data
	 *
	 * @return void
	 */
	private function configureSentryContext(Throwable $throwable, array $data = []): void
	{
		if (class_exists(Scope::class)) {
			configureScope(function (Scope $scope) use ($throwable, $data): void {
				$scope->setContext(
					'Custom Failed Job Details',
					array_merge(
						$this->packSentryData($throwable),
						$data
					)
				);
			});
		}
	}
}
