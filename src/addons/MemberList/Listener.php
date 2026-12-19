<?php

namespace MemberList;

class Listener
{
	/**
	 * controller_pre_dispatch: if the forum is behind Cloudflare, it tells us the visitor's country
	 * in the CF-IPCountry header. Record it once per session; it beats looking the IP up.
	 */
	public static function controllerPreDispatch(\XF\Mvc\Controller $controller, $action, \XF\Mvc\ParameterBag $params)
	{
		if (!($controller instanceof \XF\Pub\Controller\AbstractController))
		{
			return;
		}

		$visitor = \XF::visitor();
		if (!$visitor->user_id)
		{
			return;
		}

		$code = strtoupper(substr(strval(\XF::app()->request()->getServer('HTTP_CF_IPCOUNTRY', '')), 0, 2));
		if (!preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX' || $code === 'T1')
		{
			return;
		}

		try
		{
			$session = $controller->session();
			if ($session->get('mlCountry') === $code)
			{
				return;
			}

			\XF::db()->query('
				INSERT INTO xf_ml_user_geo (user_id, country_code, country_source, lookup_date)
				VALUES (?, ?, \'cf\', ?)
				ON DUPLICATE KEY UPDATE country_code = VALUES(country_code),
					country_source = VALUES(country_source), lookup_date = VALUES(lookup_date)
			', [$visitor->user_id, $code, \XF::$time]);

			$session->set('mlCountry', $code);
		}
		catch (\Exception $e)
		{
			// Never break a page view over this.
		}
	}
}
