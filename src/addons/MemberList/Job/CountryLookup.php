<?php

namespace MemberList\Job;

use XF\Job\AbstractJob;

class CountryLookup extends AbstractJob
{
	protected $defaultData = [
		'synced' => false,
		'done' => 0,
	];

	public function run($maxRunTime)
	{
		$start = microtime(true);
		/** @var \MemberList\Repository\MemberList $repo */
		$repo = $this->app->repository('MemberList:MemberList');

		if (!$this->data['synced'])
		{
			$repo->syncLastIps();
			$this->data['synced'] = true;
			return $this->resume();
		}

		if (!$this->app->options()->mlCountryLookup)
		{
			return $this->complete();
		}

		do
		{
			$ips = $repo->getIpsToLookUp(100);
			if (!$ips)
			{
				return $this->complete();
			}

			$result = $repo->lookUpCountries($ips);
			$this->data['done'] += $result['done'];

			if ($result['wait'] !== null)
			{
				if ($result['wait'] < 0)
				{
					// The lookup service is unreachable. The hourly cron tries again later.
					return $this->complete();
				}
				$resume = $this->resume();
				if (property_exists($resume, 'continueDate'))
				{
					$resume->continueDate = \XF::$time + $result['wait'] + 1;
					return $resume;
				}
				return $this->complete();
			}
		}
		while (microtime(true) - $start < $maxRunTime);

		return $this->resume();
	}

	public function getStatusMessage()
	{
		return \XF::phrase('ml_looking_up_countries') . ' (' . \XF::language()->numberFormat($this->data['done']) . ')';
	}

	public function canCancel()
	{
		return true;
	}

	public function canTriggerByChoice()
	{
		return false;
	}
}
