<?php

namespace MemberList;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Create;

class Setup extends AbstractSetup
{
	use StepRunnerInstallTrait;
	use StepRunnerUpgradeTrait;
	use StepRunnerUninstallTrait;

	// ################################ INSTALL ################################

	public function installStep1()
	{
		$sm = $this->schemaManager();
		if (!$sm->tableExists('xf_ml_user_geo'))
		{
			// Last known IP address of each member. (The country columns are no longer used.)
			$sm->createTable('xf_ml_user_geo', function (Create $table)
			{
				$table->addColumn('user_id', 'int')->unsigned()->primaryKey();
				$table->addColumn('ip', 'varbinary', 16)->setDefault('');
				$table->addColumn('ip_date', 'int')->unsigned()->setDefault(0);
				$table->addColumn('country_code', 'varchar', 2)->setDefault('');
				// 'cf' = Cloudflare visitor header, 'lookup' = looked up from the IP address.
				$table->addColumn('country_source', 'varchar', 10)->setDefault('');
				$table->addColumn('lookup_date', 'int')->unsigned()->setDefault(0);
				$table->addKey('ip');
				$table->addKey('country_code');
			});
		}
	}

	public function installStep2()
	{
		$this->grantViewPermission();
	}

	protected function grantViewPermission()
	{
		// Every group that can view member profiles (registered members, but also admins and
		// moderators whose main group isn't Registered) can open the list. Guests are asked to log in.
		$this->applyGlobalPermission('memberList', 'view', 'general', 'viewProfile');

		$this->db()->insertBulk('xf_permission_entry', [[
			'user_group_id' => 2,
			'user_id' => 0,
			'permission_group_id' => 'memberList',
			'permission_id' => 'view',
			'permission_value' => 'allow',
			'permission_value_int' => 0,
		]], true);
	}

	public function postInstall(array &$stateChanges)
	{
		$this->app->jobManager()->enqueueUnique('permissionRebuild', 'XF:PermissionRebuild', [], false);
		$this->installTranslations();
		// Fill in last IP addresses in the background.
		$this->app->jobManager()->enqueueUnique('mlCountryLookup', 'MemberList:CountryLookup', [], false);
	}

	protected function installTranslations()
	{
		try
		{
			\MemberList\Translations\Installer::install();
		}
		catch (\Exception $e)
		{
			\XF::logException($e, false, 'Member List translations: ');
		}
	}

	// ################################ UPGRADE ################################

	// Future upgrade steps go here as upgradeVERSIONIDStepN().

	public function upgrade1000170Step1()
	{
		// Make sure registered members have the view permission, and fill in IPs straight away.
		$this->grantViewPermission();
		$this->app->jobManager()->enqueueUnique('permissionRebuild', 'XF:PermissionRebuild', [], false);
		$this->app->jobManager()->enqueueUnique('mlCountryLookup', 'MemberList:CountryLookup', [], false);
	}

	public function upgrade1000270Step1()
	{
		// 1.0.1 only gave the permission to the Registered group; admins whose main group is
		// Administrative didn't get the tab.
		$this->grantViewPermission();
		$this->app->jobManager()->enqueueUnique('permissionRebuild', 'XF:PermissionRebuild', [], false);
	}

	public function upgrade1000270Step2()
	{
		// The "Show ... column" options became the Columns page: carry the choices over.
		$db = $this->db();
		$old = $db->fetchPairs("SELECT option_id, option_value FROM xf_option WHERE option_id LIKE 'mlShow%'");
		if (!$old)
		{
			return;
		}
		$repo = \XF::repository('MemberList:MemberList');
		$order = [];
		$public = [];
		$admin = [];
		foreach ($repo->getColumnConfig() AS $key => $flags)
		{
			$order[] = $key;
			$optionId = 'mlShow' . ucfirst($key);
			$public[$key] = isset($old[$optionId]) ? (bool)intval($old[$optionId]) : $flags['public'];
			$admin[$key] = $flags['admin'];
		}
		$repo->saveColumnConfig($order, $public, $admin);
	}

	public function postUpgrade($previousVersion, array &$stateChanges)
	{
		$this->installTranslations();
	}

	// ############################### UNINSTALL ###############################

	public function uninstallStep1()
	{
		$this->schemaManager()->dropTable('xf_ml_user_geo');
	}

	public function uninstallStep2()
	{
		$db = $this->db();
		$db->delete('xf_permission_entry', 'permission_group_id = ?', 'memberList');
		$db->delete('xf_permission_entry_content', 'permission_group_id = ?', 'memberList');
		$db->delete('xf_data_registry', 'data_key IN (\'mlLastIpId\', \'mlColumns\')');
		$db->delete('xf_phrase', 'addon_id = ? AND language_id > 0', 'MemberList');
	}
}
