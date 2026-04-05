<?php

namespace TntSoft\LaravelBase\Concerns;

trait EnumerableTrait
{
	public static function toCommaDelimitedString(): string
	{
		return implode(separator: ',', array: collect(self::cases())->pluck('value')->toArray());
	}

	public static function toArray(): array
	{
		return collect(self::cases())->pluck('value')->toArray();
	}
}
