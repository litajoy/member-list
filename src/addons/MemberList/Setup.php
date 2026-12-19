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
			// Last known IP address and country of each member.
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
		// Registered members can open the list (guests are asked to log in).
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
		// Fill in last IP addresses and countries in the background.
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
		$db->delete('xf_data_registry', 'data_key = ?', 'mlLastIpId');
		$db->delete('xf_phrase', 'addon_id = ? AND language_id > 0', 'MemberList');
	}
}
