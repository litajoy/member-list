<?php

namespace MemberList\Admin\Controller;

use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class MemberList extends AbstractController
{
	protected function preDispatchController($action, ParameterBag $params)
	{
		$visitor = \XF::visitor();
		if (!$visitor->hasAdminPermission('memberList') && !$visitor->hasAdminPermission('user'))
		{
			throw $this->exception($this->noPermission());
		}
	}

	public function actionIndex()
	{
		$repo = $this->getMemberListRepo();
		$columns = $repo->getVisibleColumns('admin', true);
		$input = $repo->normalizeInput($this->getListInput(), $columns);

		// Pick up IP addresses logged since the last check (quick: only new log rows are read).
		try
		{
			$repo->syncLastIps(5);
		}
		catch (\Exception $e)
		{
			\XF::logException($e, false, 'Member List IP sync: ');
		}

		list($rows, $total) = $repo->getMembers($input, $columns, 'admin', true);

		return $this->view('MemberList:MemberList\Index', 'ml_admin_member_list', [
			'rows' => $rows,
			'total' => $total,
			'page' => $input['page'],
			'perPage' => $input['per_page'],
			'input' => $input,
			'columns' => $repo->getHeaderColumns($input, $columns, 'admin:member-list'),
			'letters' => $repo->getLetterLinks($input, $columns, 'admin:member-list'),
			'linkParams' => $repo->getLinkParams($input, $columns),
			'groups' => $repo->getUserGroupTitles(),
			'perPageChoices' => array_combine($repo::PER_PAGE_CHOICES, $repo::PER_PAGE_CHOICES),
			'geoStats' => $repo->getGeoStats(),
		]);
	}

	public function actionFilter()
	{
		$repo = $this->getMemberListRepo();
		$columns = $repo->getVisibleColumns('admin', true);
		$input = $repo->normalizeInput($this->getListInput(), $columns);

		return $this->redirect($this->buildLink('member-list', null, $repo->getLinkParams($input, $columns)));
	}

	/**
	 * "Update IP addresses now".
	 */
	public function actionLookup()
	{
		$this->assertPostOnly();

		$updated = $this->getMemberListRepo()->syncLastIps(20);
		// Anything left over continues in the background.
		$this->app->jobManager()->enqueueUnique('mlCountryLookup', 'MemberList:CountryLookup', [], false);

		return $this->redirect($this->buildLink('member-list'), \XF::phrase('ml_ips_updated', [
			'count' => \XF::language()->numberFormat($updated),
		]));
	}

	/**
	 * One settings screen: general settings and the column layout.
	 */
	public function actionSettings()
	{
		$repo = $this->getMemberListRepo();
		$defs = $repo->getColumnDefinitions();
		$options = $this->options();

		$columns = [];
		$sortChoices = [];
		foreach ($repo->getColumnConfig() AS $key => $flags)
		{
			$label = \XF::phrase($defs[$key]['phrase']);
			$columns[] = [
				'key' => $key,
				'label' => $label,
				'public' => $flags['public'] || $key === 'username',
				'admin' => $flags['admin'] || $key === 'username',
				'locked' => $key === 'username',
				'publicAllowed' => !in_array($key, $repo::ADMIN_ONLY, true),
				'staffOnly' => in_array($key, $repo::STAFF_ONLY, true),
			];
			if (!in_array($key, $repo::ADMIN_ONLY, true) && !in_array($key, $repo::STAFF_ONLY, true))
			{
				$sortChoices[$key] = $label;
			}
		}

		return $this->view('MemberList:MemberList\Settings', 'ml_admin_settings', [
			'columns' => $columns,
			'sortChoices' => $sortChoices,
			'perPage' => intval($options->mlPerPage ?? 50),
			'defaultSort' => strval($options->mlDefaultSort ?? 'username'),
		]);
	}

	public function actionColumns()
	{
		return $this->redirectPermanently($this->buildLink('member-list/settings'));
	}

	public function actionSettingsSave()
	{
		$this->assertPostOnly();

		$input = $this->filter([
			'order' => 'array-str',
			'public' => 'array-bool',
			'admin' => 'array-bool',
			'per_page' => 'uint',
			'default_sort' => 'str',
			'exit' => 'bool',
		]);

		$repo = $this->getMemberListRepo();
		$repo->saveColumnConfig($input['order'], $input['public'], $input['admin']);

		$defs = $repo->getColumnDefinitions();
		$this->repository('XF:Option')->updateOptions([
			'mlPerPage' => max(10, min(500, $input['per_page'] ?: 50)),
			'mlDefaultSort' => isset($defs[$input['default_sort']]) ? $input['default_sort'] : 'username',
		]);

		return $this->redirect(
			$this->buildLink($input['exit'] ? 'member-list' : 'member-list/settings'),
			\XF::phrase('ml_settings_saved')
		);
	}

	protected function getListInput()
	{
		return $this->filter([
			'sort' => 'str',
			'dir' => 'str',
			'letter' => 'str',
			'q' => 'str',
			'group' => 'uint',
			'state' => 'str',
			'per_page' => 'uint',
			'page' => 'uint',
		]);
	}

	/**
	 * @return \MemberList\Repository\MemberList
	 */
	protected function getMemberListRepo()
	{
		return $this->repository('MemberList:MemberList');
	}
}
