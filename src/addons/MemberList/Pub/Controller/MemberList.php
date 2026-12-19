<?php

namespace MemberList\Pub\Controller;

use XF\Mvc\ParameterBag;
use XF\Pub\Controller\AbstractController;

class MemberList extends AbstractController
{
	protected function preDispatchController($action, ParameterBag $params)
	{
		$this->assertRegistrationRequired();

		$visitor = \XF::visitor();
		if (!$visitor->hasPermission('memberList', 'view') && !$visitor->is_admin && !$visitor->is_moderator)
		{
			throw $this->exception($this->noPermission());
		}
	}

	public function actionIndex()
	{
		$visitor = \XF::visitor();
		$repo = $this->getMemberListRepo();
		$staff = $visitor->canViewIps();

		$columns = $repo->getVisibleColumns('public', $staff);
		$input = $repo->normalizeInput($this->getListInput(), $columns);

		if ($staff)
		{
			// Pick up IP addresses logged since the last check (only new log rows are read).
			try
			{
				$repo->syncLastIps(2);
			}
			catch (\Exception $e)
			{
				\XF::logException($e, false, 'Member List IP sync: ');
			}
		}

		list($rows, $total) = $repo->getMembers($input, $columns, 'public', $visitor->canBypassUserPrivacy());

		return $this->view('MemberList:MemberList\Index', 'ml_member_list', [
			'rows' => $rows,
			'total' => $total,
			'page' => $input['page'],
			'perPage' => $input['per_page'],
			'input' => $input,
			'columns' => $repo->getHeaderColumns($input, $columns, 'memberlist'),
			'letters' => $repo->getLetterLinks($input, $columns, 'memberlist'),
			'linkParams' => $repo->getLinkParams($input, $columns),
			'groups' => $repo->getUserGroupTitles(),
			'countries' => $staff ? $repo->getCountryChoices() : [],
			'perPageChoices' => array_combine($repo::PER_PAGE_CHOICES, $repo::PER_PAGE_CHOICES),
			'staff' => $staff,
			// The search fields stay hidden behind the Search button unless a search is in use.
			'searchOpen' => ($input['q'] !== '' || $input['group'] || $input['country'] !== ''
				|| $input['per_page'] != $repo->normalizeInput([], $columns)['per_page']),
			'filtered' => ($input['q'] !== '' || $input['group'] || $input['country'] !== '' || $input['letter'] !== ''),
		]);
	}

	/**
	 * The filter form posts here and is sent on to a clean, shareable list link.
	 */
	public function actionFilter()
	{
		$repo = $this->getMemberListRepo();
		$columns = $repo->getVisibleColumns('public', \XF::visitor()->canViewIps());
		$input = $repo->normalizeInput($this->getListInput(), $columns);

		return $this->redirect($this->buildLink('memberlist', null, $repo->getLinkParams($input, $columns)));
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
			'per_page' => 'uint',
			'page' => 'uint',
		]);
	}

	public static function getActivityDetails(array $activities)
	{
		return \XF::phrase('ml_viewing_member_list');
	}

	/**
	 * @return \MemberList\Repository\MemberList
	 */
	protected function getMemberListRepo()
	{
		return $this->repository('MemberList:MemberList');
	}
}
