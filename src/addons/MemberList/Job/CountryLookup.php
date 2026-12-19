<?php

namespace MemberList\Job;

use XF\Job\AbstractJob;

/**
 * Copies members' latest IP addresses from XenForo's IP log. (The class name is kept from the
 * versions that also looked up countries, so jobs already queued keep working.)
 */
class CountryLookup extends AbstractJob
{
	protected $defaultData = [
		'done' => 0,
	];

	public function run($maxRunTime)
	{
		/** @var \MemberList\Repository\MemberList $repo */
		$repo = $this->app->repository('MemberList:MemberList');
		$this->data['done'] += $repo->syncLastIps(max(1, $maxRunTime));

		$maxId = intval($this->app->db()->fetchOne('SELECT MAX(ip_id) FROM xf_ip'));
		if (intval($this->app->registry()->get('mlLastIpId')) >= $maxId)
		{
			return $this->complete();
		}
		return $this->resume();
	}

	public function getStatusMessage()
	{
		return \XF::phrase('ml_updating_ips') . ' (' . \XF::language()->numberFormat($this->data['done']) . ')';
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
