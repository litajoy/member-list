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
			'countries' => $repo->getCountryChoices(),
			'perPageChoices' => array_combine($repo::PER_PAGE_CHOICES, $repo::PER_PAGE_CHOICES),
			'geoStats' => $repo->getGeoStats(),
			'lookupEnabled' => (bool)$this->options()->mlCountryLookup,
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
	 * "Update IPs and countries now".
	 */
	public function actionLookup()
	{
		$this->assertPostOnly();

		$this->app->jobManager()->enqueueUnique('mlCountryLookup', 'MemberList:CountryLookup', [], false);

		return $this->redirect($this->buildLink('member-list'), \XF::phrase('ml_lookup_started'));
	}

	protected function getListInput()
	{
		return $this->filter([
			'sort' => 'str',
			'dir' => 'str',
			'letter' => 'str',
			'q' => 'str',
			'group' => 'uint',
			'country' => 'str',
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
