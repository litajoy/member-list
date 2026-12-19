<?php

namespace MemberList\Repository;

use XF\Mvc\Entity\Repository;

class MemberList extends Repository
{
	const PER_PAGE_CHOICES = [25, 50, 100, 200];

	/**
	 * Every column the list knows. sql = sort expression, dir = direction of the first click
	 * (numbers and dates start with the highest, like vBulletin did).
	 */
	public function getColumnDefinitions($bypassPrivacy = true)
	{
		return [
			'username' => ['phrase' => 'ml_col_username', 'sql' => 'user.username', 'dir' => 'asc', 'numeric' => false],
			'group' => ['phrase' => 'ml_col_group', 'sql' => 'ug.title', 'dir' => 'asc', 'numeric' => false, 'emptyLast' => true],
			'email' => ['phrase' => 'ml_col_email', 'sql' => 'user.email', 'dir' => 'asc', 'numeric' => false],
			'state' => ['phrase' => 'ml_col_state', 'sql' => 'user.user_state', 'dir' => 'asc', 'numeric' => false],
			'joined' => ['phrase' => 'ml_col_joined', 'sql' => 'user.register_date', 'dir' => 'desc', 'numeric' => false],
			'activity' => [
				'phrase' => 'ml_col_activity',
				// Members who hide their online status sort as "never" for people who can't see it.
				'sql' => $bypassPrivacy ? 'user.last_activity' : 'IF(user.visible, user.last_activity, 0)',
				'dir' => 'desc',
				'numeric' => false,
			],
			'posts' => ['phrase' => 'ml_col_posts', 'sql' => 'user.message_count', 'dir' => 'desc', 'numeric' => true],
			'reactions' => ['phrase' => 'ml_col_reactions', 'sql' => 'user.reaction_score', 'dir' => 'desc', 'numeric' => true],
			'points' => ['phrase' => 'ml_col_points', 'sql' => 'user.trophy_points', 'dir' => 'desc', 'numeric' => true],
			'location' => ['phrase' => 'ml_col_location', 'sql' => 'profile.location', 'dir' => 'asc', 'numeric' => false, 'emptyLast' => true],
			'ip' => ['phrase' => 'ml_col_ip', 'sql' => 'geo.ip', 'dir' => 'asc', 'numeric' => false, 'emptyLast' => true],
			'country' => ['phrase' => 'ml_col_country', 'sql' => 'geo.country_code', 'dir' => 'asc', 'numeric' => false, 'emptyLast' => true],
		];
	}

	/**
	 * Columns that can never appear on the public list (email) or only make sense in the admin list (state).
	 */
	const ADMIN_ONLY = ['email', 'state'];

	/**
	 * Columns shown on the public list only to visitors who can view IP addresses.
	 */
	const STAFF_ONLY = ['ip', 'country'];

	/**
	 * Column layout: [key => ['public' => bool, 'admin' => bool]] in display order.
	 * Set on Admin CP > Member list > Columns, kept in the data registry.
	 */
	public function getColumnConfig()
	{
		$defaults = [
			'username' => ['public' => true, 'admin' => true],
			'group' => ['public' => true, 'admin' => true],
			'email' => ['public' => false, 'admin' => true],
			'state' => ['public' => false, 'admin' => true],
			'joined' => ['public' => true, 'admin' => true],
			'activity' => ['public' => true, 'admin' => true],
			'posts' => ['public' => true, 'admin' => true],
			'reactions' => ['public' => true, 'admin' => true],
			'points' => ['public' => true, 'admin' => false],
			'location' => ['public' => true, 'admin' => false],
			'ip' => ['public' => true, 'admin' => true],
			'country' => ['public' => true, 'admin' => true],
		];

		$saved = \XF::app()->registry()->get('mlColumns');
		if (!is_array($saved) || !$saved)
		{
			return $defaults;
		}

		$config = [];
		foreach ($saved AS $key => $flags)
		{
			if (isset($defaults[$key]) && is_array($flags))
			{
				$config[$key] = [
					'public' => !empty($flags['public']),
					'admin' => !empty($flags['admin']),
				];
			}
		}
		// Columns added in later versions go at the end with their defaults.
		foreach ($defaults AS $key => $flags)
		{
			if (!isset($config[$key]))
			{
				$config[$key] = $flags;
			}
		}
		return $config;
	}

	public function saveColumnConfig(array $order, array $public, array $admin)
	{
		$known = $this->getColumnDefinitions();
		$config = [];
		foreach (array_merge($order, array_keys($known)) AS $key)
		{
			if (!isset($known[$key]) || isset($config[$key]))
			{
				continue;
			}
			$config[$key] = [
				'public' => $key === 'username' || (!empty($public[$key]) && !in_array($key, self::ADMIN_ONLY, true)),
				'admin' => $key === 'username' || !empty($admin[$key]),
			];
		}
		\XF::app()->registry()->set('mlColumns', $config);
		return $config;
	}

	/**
	 * @param string $context 'public' or 'admin'
	 * @param bool $staff can see IP addresses and countries
	 *
	 * @return string[] column keys in display order
	 */
	public function getVisibleColumns($context, $staff)
	{
		$columns = [];
		foreach ($this->getColumnConfig() AS $key => $flags)
		{
			if ($context === 'admin')
			{
				if ($flags['admin'] || $key === 'username')
				{
					$columns[] = $key;
				}
				continue;
			}

			if (!$flags['public'] && $key !== 'username')
			{
				continue;
			}
			if (in_array($key, self::ADMIN_ONLY, true) || (!$staff && in_array($key, self::STAFF_ONLY, true)))
			{
				continue;
			}
			$columns[] = $key;
		}
		return $columns;
	}

	/**
	 * Letter bar: # (anything else), A-Z, then Russian letters.
	 */
	public function getLetters()
	{
		$letters = range('A', 'Z');
		foreach (preg_split('//u', 'АБВГДЕЖЗИЙКЛМНОПРСТУФХЦЧШЩЭЮЯ', -1, PREG_SPLIT_NO_EMPTY) AS $l)
		{
			$letters[] = $l;
		}
		return $letters;
	}

	/**
	 * Cleans the list's query string input.
	 */
	public function normalizeInput(array $input, array $columns)
	{
		$defs = $this->getColumnDefinitions();

		$sort = strval($input['sort'] ?? '');
		if (!in_array($sort, $columns, true))
		{
			$sort = strval($this->options()->mlDefaultSort ?? 'username');
			if (!in_array($sort, $columns, true))
			{
				$sort = 'username';
			}
		}

		$dir = strtolower(strval($input['dir'] ?? ''));
		if ($dir !== 'asc' && $dir !== 'desc')
		{
			$dir = $defs[$sort]['dir'];
		}

		$letter = strval($input['letter'] ?? '');
		if ($letter !== '#' && !in_array($letter, $this->getLetters(), true))
		{
			$letter = '';
		}

		$perPage = intval($input['per_page'] ?? 0);
		if (!in_array($perPage, self::PER_PAGE_CHOICES, true))
		{
			$perPage = max(10, min(500, intval($this->options()->mlPerPage ?? 50)));
		}

		$country = strtoupper(strval($input['country'] ?? ''));
		if (!preg_match('/^[A-Z]{2}$/', $country) && $country !== '-')
		{
			$country = '';
		}

		$state = strval($input['state'] ?? '');
		if (!in_array($state, ['valid', 'email_confirm', 'email_confirm_edit', 'email_bounce', 'moderated', 'rejected', 'disabled', 'banned'], true))
		{
			$state = '';
		}

		return [
			'sort' => $sort,
			'dir' => $dir,
			'letter' => $letter,
			'q' => trim(strval($input['q'] ?? '')),
			'group' => intval($input['group'] ?? 0),
			'country' => in_array('country', $columns, true) ? $country : '',
			'state' => $state,
			'per_page' => $perPage,
			'page' => max(1, intval($input['page'] ?? 1)),
		];
	}

	/**
	 * Query string for links: only values that differ from the defaults.
	 */
	public function getLinkParams(array $input, array $columns, array $override = [])
	{
		$input = array_merge($input, $override);
		$defaults = $this->normalizeInput([], $columns);
		$defs = $this->getColumnDefinitions();

		$params = [];
		if ($input['sort'] !== $defaults['sort'])
		{
			$params['sort'] = $input['sort'];
		}
		if ($input['dir'] !== $defs[$input['sort']]['dir'])
		{
			$params['dir'] = $input['dir'];
		}
		foreach (['letter', 'q', 'group', 'country', 'state', 'per_page'] AS $key)
		{
			$value = $input[$key];
			if ($value !== '' && $value !== 0 && $value !== $defaults[$key])
			{
				$params[$key] = $value;
			}
		}
		if (!empty($override['page']) && $override['page'] > 1)
		{
			$params['page'] = $override['page'];
		}
		return $params;
	}

	/**
	 * @param array $input normalized input
	 * @param array $columns visible columns
	 * @param string $context 'public' or 'admin'
	 * @param bool $bypassPrivacy visitor may see hidden online status
	 *
	 * @return array [rows, total]
	 */
	public function getMembers(array $input, array $columns, $context, $bypassPrivacy)
	{
		$db = $this->db();
		$defs = $this->getColumnDefinitions($bypassPrivacy);

		$where = [];
		if ($context !== 'admin')
		{
			$where[] = "user.user_state = 'valid'";
			$where[] = 'user.is_banned = 0';
		}
		else if ($input['state'] === 'banned')
		{
			$where[] = 'user.is_banned = 1';
		}
		else if ($input['state'] !== '')
		{
			$where[] = 'user.user_state = ' . $db->quote($input['state']);
		}

		if ($input['letter'] === '#')
		{
			$letters = [];
			foreach ($this->getLetters() AS $l)
			{
				$letters[] = $l;
				$letters[] = mb_strtolower($l, 'UTF-8');
			}
			$letters[] = 'Ё';
			$letters[] = 'ё';
			$where[] = 'LEFT(user.username, 1) NOT IN (' . $db->quote($letters) . ')';
		}
		else if ($input['letter'] !== '')
		{
			$where[] = 'user.username LIKE ' . $db->quote($input['letter'] . '%');
		}

		if ($input['q'] !== '')
		{
			$where[] = 'user.username LIKE ' . $db->quote('%' . $db->escapeLike($input['q']) . '%');
		}

		if ($input['group'])
		{
			$group = intval($input['group']);
			$where[] = "(user.user_group_id = $group OR FIND_IN_SET($group, user.secondary_group_ids))";
		}

		if ($input['country'] === '-')
		{
			$where[] = "(geo.country_code IS NULL OR geo.country_code = '')";
		}
		else if ($input['country'] !== '')
		{
			$where[] = 'geo.country_code = ' . $db->quote($input['country']);
		}

		$from = '
			FROM xf_user AS user
			LEFT JOIN xf_user_profile AS profile ON (profile.user_id = user.user_id)
			LEFT JOIN xf_ml_user_geo AS geo ON (geo.user_id = user.user_id)
			LEFT JOIN xf_user_group AS ug ON (ug.user_group_id = user.display_style_group_id)
		';
		$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

		$total = intval($db->fetchOne("SELECT COUNT(*) $from $whereSql"));

		$sortSql = $defs[$input['sort']]['sql'];
		$dir = $input['dir'] === 'desc' ? 'DESC' : 'ASC';
		$orderBy = "$sortSql $dir, user.user_id $dir";
		if (!empty($defs[$input['sort']]['emptyLast']))
		{
			// Members without a value go to the end whichever way the column is sorted.
			$orderBy = "($sortSql IS NULL OR $sortSql = '') ASC, $orderBy";
		}
		$offset = ($input['page'] - 1) * $input['per_page'];
		if ($offset >= $total && $total)
		{
			$offset = 0;
		}

		$found = $db->fetchAllKeyed("
			SELECT user.user_id, geo.ip, geo.country_code, ug.title AS group_title
			$from $whereSql
			ORDER BY $orderBy
			LIMIT " . intval($offset) . ', ' . intval($input['per_page'])
		, 'user_id');

		$rows = [];
		if ($found)
		{
			$users = $this->finder('XF:User')
				->where('user_id', array_keys($found))
				->with(['Profile'])
				->fetch();

			$language = \XF::language();
			foreach ($found AS $userId => $info)
			{
				if (!isset($users[$userId]))
				{
					continue;
				}
				$user = $users[$userId];
				$code = strval($info['country_code'] ?? '');

				$activity = ($bypassPrivacy || $user->visible) ? intval($user->last_activity) : 0;
				$rows[] = [
					'user' => $user,
					// Plain dd/mm/yyyy everywhere: no "today", "yesterday" or weekday names.
					'joinedText' => $this->formatDate($user->register_date, $language),
					'activityText' => $activity ? $this->formatDate($activity, $language) : '',
					'group' => strval($info['group_title'] ?? ''),
					'activity' => ($bypassPrivacy || $user->visible) ? intval($user->last_activity) : 0,
					'ip' => !empty($info['ip']) ? \XF\Util\Ip::convertIpBinaryToString($info['ip']) : '',
					'country' => $code ? [
						'code' => $code,
						'flag' => $this->getFlagEmoji($code),
						'name' => $this->getCountryName($code, $language),
					] : null,
					'banned' => (bool)$user->is_banned,
					'state' => \XF::phrase('ml_state_' . ($user->is_banned ? 'banned' : $user->user_state)),
				];
			}
		}

		return [$rows, $total];
	}

	/**
	 * Header cells: label, link that sorts by the column (clicking the active column flips direction).
	 */
	public function getHeaderColumns(array $input, array $columns, $route)
	{
		$defs = $this->getColumnDefinitions();
		$router = \XF::app()->router(strpos($route, 'admin:') === 0 ? 'admin' : 'public');
		$route = preg_replace('/^admin:/', '', $route);

		$out = [];
		foreach ($columns AS $key)
		{
			$active = ($input['sort'] === $key);
			$dir = $active
				? ($input['dir'] === 'asc' ? 'desc' : 'asc')
				: $defs[$key]['dir'];

			$params = $this->getLinkParams($input, $columns, ['sort' => $key, 'dir' => $dir]);

			$out[] = [
				'key' => $key,
				'label' => \XF::phrase($defs[$key]['phrase']),
				'numeric' => $defs[$key]['numeric'],
				'active' => $active,
				'dir' => $input['dir'],
				'url' => $router->buildLink($route, null, $params),
			];
		}
		return $out;
	}

	public function getLetterLinks(array $input, array $columns, $route)
	{
		$router = \XF::app()->router(strpos($route, 'admin:') === 0 ? 'admin' : 'public');
		$route = preg_replace('/^admin:/', '', $route);

		$out = [[
			'label' => \XF::phrase('ml_all'),
			'active' => $input['letter'] === '',
			'url' => $router->buildLink($route, null, $this->getLinkParams($input, $columns, ['letter' => ''])),
		]];
		foreach (array_merge(['#'], $this->getLetters()) AS $letter)
		{
			$out[] = [
				'label' => $letter,
				'active' => $input['letter'] === $letter,
				'url' => $router->buildLink($route, null, $this->getLinkParams($input, $columns, ['letter' => $letter])),
			];
		}
		return $out;
	}

	public function formatDate($timestamp, $language = null)
	{
		$timestamp = intval($timestamp);
		if (!$timestamp)
		{
			return '';
		}
		$language = $language ?: \XF::language();
		return $language->date($timestamp, 'd/m/Y');
	}

	public function getUserGroupTitles()
	{
		return $this->db()->fetchPairs('SELECT user_group_id, title FROM xf_user_group ORDER BY title');
	}

	/**
	 * Countries that occur, with member counts, for the filter.
	 */
	public function getCountryChoices()
	{
		$language = \XF::language();
		$choices = [];
		foreach ($this->db()->fetchPairs("
			SELECT country_code, COUNT(*) FROM xf_ml_user_geo
			WHERE country_code <> '' GROUP BY country_code
		") AS $code => $count)
		{
			$choices[$code] = $this->getFlagEmoji($code) . ' ' . $this->getCountryName($code, $language)
				. ' (' . $language->numberFormat($count) . ')';
		}
		asort($choices);
		return $choices;
	}

	public function getFlagEmoji($code)
	{
		$code = strtoupper($code);
		if (!preg_match('/^[A-Z]{2}$/', $code))
		{
			return '';
		}
		$flag = '';
		foreach (str_split($code) AS $char)
		{
			$flag .= mb_chr(0x1F1E6 + ord($char) - 65, 'UTF-8');
		}
		return $flag;
	}

	public function getCountryName($code, $language = null)
	{
		static $cache = [];
		$language = $language ?: \XF::language();
		$locale = str_replace('-', '_', method_exists($language, 'getLanguageCode') ? strval($language->getLanguageCode()) : 'en');
		$key = $locale . $code;
		if (isset($cache[$key]))
		{
			return $cache[$key];
		}

		$name = $code;
		if (class_exists('Locale'))
		{
			$display = \Locale::getDisplayRegion('und_' . $code, $locale ?: 'en');
			if ($display && $display !== $code)
			{
				$name = $display;
			}
		}
		return $cache[$key] = $name;
	}

	// ############################ IP AND COUNTRY ############################

	/**
	 * Copies each member's most recent IP address from XenForo's IP log. Only rows logged since the
	 * last run are read, in chunks. A new IP clears a looked-up country so it is looked up again.
	 *
	 * @return int members whose IP was updated
	 */
	public function syncLastIps($maxRunTime = 20)
	{
		$db = $this->db();
		$registry = \XF::app()->registry();
		$lastId = intval($registry->get('mlLastIpId'));
		$maxId = intval($db->fetchOne('SELECT MAX(ip_id) FROM xf_ip'));
		$start = microtime(true);
		$updated = 0;

		while ($lastId < $maxId)
		{
			$toId = min($maxId, $lastId + 50000);

			// Latest IP per member in this chunk of the log.
			$latest = $db->fetchAllKeyed('
				SELECT ip.user_id, ip.ip, ip.log_date
				FROM xf_ip AS ip
				INNER JOIN (
					SELECT user_id, MAX(ip_id) AS max_id
					FROM xf_ip
					WHERE ip_id > ? AND ip_id <= ? AND user_id > 0
					GROUP BY user_id
				) AS latest ON (latest.max_id = ip.ip_id)
			', 'user_id', [$lastId, $toId]);

			if ($latest)
			{
				$existing = $db->fetchAllKeyed('
					SELECT user_id, ip, country_source FROM xf_ml_user_geo
					WHERE user_id IN (' . $db->quote(array_keys($latest)) . ')
				', 'user_id');

				$db->beginTransaction();
				foreach ($latest AS $userId => $row)
				{
					$old = $existing[$userId] ?? null;
					if (!$old)
					{
						$db->query('INSERT IGNORE INTO xf_ml_user_geo (user_id, ip, ip_date) VALUES (?, ?, ?)',
							[$userId, $row['ip'], $row['log_date']]);
					}
					else if ($old['ip'] !== $row['ip'])
					{
						$update = ['ip' => $row['ip'], 'ip_date' => $row['log_date'], 'lookup_date' => 0];
						if ($old['country_source'] !== 'cf')
						{
							$update['country_code'] = '';
							$update['country_source'] = '';
						}
						$db->update('xf_ml_user_geo', $update, 'user_id = ?', $userId);
					}
					else
					{
						$db->update('xf_ml_user_geo', ['ip_date' => $row['log_date']], 'user_id = ?', $userId);
					}
					$updated++;
				}
				$db->commit();
			}

			$lastId = $toId;
			$registry->set('mlLastIpId', $lastId);

			if (microtime(true) - $start > $maxRunTime)
			{
				break;
			}
		}

		return $updated;
	}

	/**
	 * @return string[] IP addresses (as text) whose country is not known yet
	 */
	public function getIpsToLookUp($limit)
	{
		$binary = $this->db()->fetchAllColumn("
			SELECT DISTINCT ip FROM xf_ml_user_geo
			WHERE ip <> '' AND country_code = '' AND lookup_date < ?
			LIMIT " . intval($limit)
		, \XF::$time - 30 * 86400);

		$ips = [];
		foreach ($binary AS $bin)
		{
			$ip = \XF\Util\Ip::convertIpBinaryToString($bin);
			if ($ip)
			{
				$ips[$ip] = $bin;
			}
		}
		return $ips;
	}

	/**
	 * Looks up countries with the free ip-api.com batch service (up to 100 IPs per request,
	 * 15 requests a minute). If that can't be reached (some hosts block plain HTTP), falls back to
	 * the HTTPS service api.country.is, one address at a time. Failed or private addresses are
	 * retried after 30 days.
	 *
	 * @param array $ips [ip text => ip binary]
	 *
	 * @return array ['done' => int, 'found' => int, 'wait' => null | seconds to wait | -1 when unreachable, 'error' => string]
	 */
	public function lookUpCountries(array $ips)
	{
		$found = [];
		$wait = null;
		$error = '';
		$client = \XF::app()->http()->client();

		try
		{
			$response = $client->post('http://ip-api.com/batch?fields=status,countryCode,query', [
				'json' => array_keys($ips),
				'timeout' => 15,
				'http_errors' => false,
			]);

			$status = $response->getStatusCode();
			$ttl = intval($response->getHeaderLine('X-Ttl'));
			if ($status == 429)
			{
				return ['done' => 0, 'found' => 0, 'wait' => max(5, $ttl), 'error' => ''];
			}
			$results = $status == 200 ? json_decode(strval($response->getBody()), true) : null;
			if (!is_array($results))
			{
				throw new \RuntimeException("ip-api.com answered HTTP $status");
			}
			foreach ($results AS $result)
			{
				if (!empty($result['query']) && ($result['status'] ?? '') === 'success'
					&& preg_match('/^[A-Z]{2}$/', strval($result['countryCode'] ?? '')))
				{
					$found[$result['query']] = $result['countryCode'];
				}
			}
			$remaining = $response->getHeaderLine('X-Rl');
			if ($remaining !== '' && intval($remaining) <= 0)
			{
				$wait = max(1, $ttl);
			}
		}
		catch (\Exception $e)
		{
			$error = 'ip-api.com: ' . $e->getMessage();

			// Fallback: HTTPS, one address per request, so only a slice per run.
			$ips = array_slice($ips, 0, 25, true);
			$fallbackOk = false;
			$checked = [];
			foreach ($ips AS $ip => $bin)
			{
				try
				{
					$response = $client->get('https://api.country.is/' . $ip, [
						'timeout' => 10,
						'http_errors' => false,
					]);
					$status = $response->getStatusCode();
					if ($status == 429)
					{
						break;
					}
					$fallbackOk = true;
					$checked[$ip] = $bin;
					$data = $status == 200 ? json_decode(strval($response->getBody()), true) : null;
					if (is_array($data) && preg_match('/^[A-Z]{2}$/', strval($data['country'] ?? '')))
					{
						$found[$ip] = $data['country'];
					}
				}
				catch (\Exception $e2)
				{
					$error .= '; api.country.is: ' . $e2->getMessage();
					break;
				}
			}

			if (!$fallbackOk)
			{
				\XF::logError('Member List country lookup failed. ' . $error);
				return ['done' => 0, 'found' => 0, 'wait' => -1, 'error' => $error];
			}
			$wait = null;
			$ips = $checked;
		}

		$db = $this->db();
		$db->beginTransaction();
		foreach ($ips AS $ip => $bin)
		{
			$db->query("
				UPDATE xf_ml_user_geo
				SET country_code = ?, country_source = ?, lookup_date = ?
				WHERE ip = ? AND country_source <> 'cf'
			", [$found[$ip] ?? '', isset($found[$ip]) ? 'lookup' : '', \XF::$time, $bin]);
		}
		$db->commit();

		return ['done' => count($ips), 'found' => count($found), 'wait' => $wait, 'error' => ''];
	}

	public function getGeoStats()
	{
		return $this->db()->fetchRow("
			SELECT COUNT(*) AS total,
				SUM(ip <> '') AS with_ip,
				SUM(country_code <> '') AS known,
				SUM(country_code = '' AND ip <> '' AND lookup_date = 0) AS pending
			FROM xf_ml_user_geo
		") ?: ['total' => 0, 'with_ip' => 0, 'known' => 0, 'pending' => 0];
	}
}
