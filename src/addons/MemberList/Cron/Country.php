<?php

namespace MemberList\Cron;

class Country
{
	/**
	 * Hourly: pick up new IP addresses and look up countries in the background.
	 */
	public static function run()
	{
		\XF::app()->jobManager()->enqueueUnique('mlCountryLookup', 'MemberList:CountryLookup', [], false);
	}
}
