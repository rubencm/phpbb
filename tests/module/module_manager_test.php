<?php
/**
 *
 * This file is part of the phpBB Forum Software package.
 *
 * @copyright (c) phpBB Limited <https://www.phpbb.com>
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 * For full copyright and license information, please see
 * the docs/CREDITS.txt file.
 *
 */

use phpbb\cache\driver\driver_interface as cache_driver_interface;
use phpbb\db\driver\driver_interface as db_driver_interface;
use phpbb\di\service_collection;
use phpbb\extension\manager as extension_manager;
use phpbb\finder\finder;
use phpbb\module\controller_interface;
use phpbb\module\module_info;
use phpbb\module\module_manager;
use phpbb\module\module_mode;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

class phpbb_test_mcp_sample_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'mcp',
			'MCP_SAMPLE',
			[
				'front'	=> new module_mode('MCP_SAMPLE_FRONT', ['MCP_MAIN'], 'acl_m_'),
			]
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

abstract class phpbb_test_abstract_controller implements controller_interface
{
}

class phpbb_test_disabled_ext_module implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'acp',
			'ACP_DISABLED_EXT_MODULE',
			[
				'settings'	=> new module_mode('SETTINGS', ['ACP_CAT_DOT_MODS'], 'ext_foo/bar'),
			]
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_test_disabled_ext_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'acp',
			'ACP_DISABLED_EXT_CONTROLLER',
			[
				'manage'	=> new module_mode('MANAGE', ['ACP_CAT_DOT_MODS'], 'ext_foo/bar', false, 'BEFORE_MOD', 'AFTER_MOD'),
			]
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_test_acp_sample_info_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'acp',
			'ACP_PHP_INFO',
			[
				'info'	=> new module_mode('ACP_PHP_INFO', ['ACP_GENERAL_TASKS'], 'acl_a_phpinfo'),
			],
			'acp_php_info'
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_test_acp_storage_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'acp',
			'ACP_STORAGE',
			[
				'main'	=> new module_mode('ACP_STORAGE', ['ACP_GENERAL_TASKS'], 'acl_a_storage'),
			],
			'acp_storage'
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_test_acp_storage_settings_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'acp',
			'ACP_STORAGE_SETTINGS',
			[
				'settings'	=> new module_mode('ACP_STORAGE_SETTINGS', ['ACP_GENERAL_TASKS'], 'acl_a_storage'),
			],
			'acp_storage_settings'
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_test_mcp_reports_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'mcp',
			'MCP_REPORTS',
			[
				'reports'	=> new module_mode('MCP_REPORTS_OPEN', ['MCP_REPORTS'], 'aclf_m_report'),
			],
			'mcp_reports'
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_test_mcp_pm_reports_controller implements controller_interface
{
	public static function get_module_info(): module_info
	{
		return new module_info(
			'mcp',
			'MCP_PM_REPORTS',
			[
				'pm_reports'	=> new module_mode('MCP_PM_REPORTS_OPEN', ['MCP_REPORTS'], 'aclf_m_report'),
			],
			'mcp_pm_reports'
		);
	}

	public function handle(string $id, string $mode, string $u_action): Response
	{
		return new Response('ok');
	}
}

class phpbb_module_module_manager_test extends phpbb_test_case
{
	public function test_module_info_dto_exports_expected_array_and_validates_modes(): void
	{
		$info = new module_info(
			'ucp',
			'UCP_PM',
			[
				'view'		=> new module_mode('UCP_PM_VIEW', ['UCP_PM'], 'cfg_allow_privmsg', false, 'BEFORE_KEY', ['mode', 'AFTER_KEY']),
				'compose'	=> new module_mode('UCP_PM_COMPOSE', ['UCP_PM'], 'cfg_allow_privmsg'),
			],
			'ucp_pm'
		);

		$this->assertSame([
			'filename'	=> 'ucp_pm',
			'title'		=> 'UCP_PM',
			'modes'		=> [
				'view'		=> [
					'title'		=> 'UCP_PM_VIEW',
					'auth'		=> 'cfg_allow_privmsg',
					'cat'		=> ['UCP_PM'],
					'display'	=> false,
					'before'	=> 'BEFORE_KEY',
					'after'		=> ['mode', 'AFTER_KEY'],
				],
				'compose'	=> [
					'title'	=> 'UCP_PM_COMPOSE',
					'auth'	=> 'cfg_allow_privmsg',
					'cat'	=> ['UCP_PM'],
				],
			],
		], $info->to_array());

		$this->expectException(\InvalidArgumentException::class);
		new module_info('acp', 'BAD', ['info' => ['not_a_dto']]);
	}

	public function test_get_module_infos_reads_controllers_statically_without_instantiating(): void
	{
		$cache = $this->createMock(cache_driver_interface::class);
		$db = $this->createMock(db_driver_interface::class);

		$finder = $this->createMock(finder::class);
		$finder->method('extension_suffix')->willReturnSelf();
		$finder->method('extension_directory')->willReturnSelf();
		$finder->method('core_path')->willReturnSelf();
		$finder->method('core_prefix')->willReturnSelf();
		$finder->method('get_classes')->willReturn([]);

		$ext_manager = $this->createMock(extension_manager::class);
		$ext_manager->method('get_finder')->willReturn($finder);

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$collection = new service_collection($container);
		$collection->add('module.acp.php_info');
		$collection->add_service_class('module.acp.php_info', phpbb_test_acp_sample_info_controller::class);
		$collection->add('module.mcp.sample');
		$collection->add_service_class('module.mcp.sample', phpbb_test_mcp_sample_controller::class);

		$manager = new module_manager($cache, $db, $ext_manager, 'phpbb_modules', './', 'php', $collection);

		$acp_infos = $manager->get_module_infos('acp');
		$this->assertArrayHasKey('acp_php_info', $acp_infos);
		$this->assertSame('ACP_PHP_INFO', $acp_infos['acp_php_info']['title']);
		$this->assertArrayNotHasKey('\\' . phpbb_test_mcp_sample_controller::class, $acp_infos);

		$mcp_infos = $manager->get_module_infos('mcp');
		$this->assertArrayHasKey('\\' . phpbb_test_mcp_sample_controller::class, $mcp_infos);
		$this->assertSame('MCP_SAMPLE', $mcp_infos['\\' . phpbb_test_mcp_sample_controller::class]['title']);
	}

	public function test_get_module_infos_discovers_disabled_extension_controllers(): void
	{
		$cache = $this->createMock(cache_driver_interface::class);
		$db = $this->createMock(db_driver_interface::class);

		$module_finder = $this->createMock(finder::class);
		$module_finder->method('extension_suffix')->willReturnSelf();
		$module_finder->method('extension_directory')->willReturnSelf();
		$module_finder->method('core_path')->willReturnSelf();
		$module_finder->method('core_prefix')->willReturnSelf();
		$module_finder->method('get_classes')->willReturn([
			'\\' . phpbb_test_disabled_ext_module::class,
		]);

		$controller_finder = $this->createMock(finder::class);
		$controller_finder->expects($this->atLeastOnce())
			->method('extension_directory')
			->with('/acp/controller')
			->willReturnSelf();
		$controller_finder->method('get_classes')->willReturn([
			'\\' . phpbb_test_disabled_ext_controller::class,
			'\\' . phpbb_test_abstract_controller::class,
			'\\' . phpbb_test_mcp_sample_controller::class,
		]);

		$finder_call = 0;
		$ext_manager = $this->createMock(extension_manager::class);
		$ext_manager->method('get_finder')
			->with(true)
			->willReturnCallback(function () use (&$finder_call, $module_finder, $controller_finder) {
				$finder_call++;
				return ($finder_call % 2 === 1) ? $module_finder : $controller_finder;
			});

		$manager = new module_manager($cache, $db, $ext_manager, 'phpbb_modules', './', 'php');

		$acp_infos = $manager->get_module_infos('acp', '', true);
		$this->assertArrayHasKey('\\' . phpbb_test_disabled_ext_module::class, $acp_infos);
		$this->assertArrayHasKey('\\' . phpbb_test_disabled_ext_controller::class, $acp_infos);
		$this->assertFalse($acp_infos['\\' . phpbb_test_disabled_ext_controller::class]['modes']['manage']['display']);
		$this->assertSame('BEFORE_MOD', $acp_infos['\\' . phpbb_test_disabled_ext_controller::class]['modes']['manage']['before']);
		$this->assertSame('AFTER_MOD', $acp_infos['\\' . phpbb_test_disabled_ext_controller::class]['modes']['manage']['after']);
		$this->assertArrayNotHasKey('\\' . phpbb_test_abstract_controller::class, $acp_infos);
		$this->assertArrayNotHasKey('\\' . phpbb_test_mcp_sample_controller::class, $acp_infos);

		$filtered = $manager->get_module_infos('acp', phpbb_test_disabled_ext_controller::class, true);
		$this->assertSame(['\\' . phpbb_test_disabled_ext_controller::class], array_keys($filtered));
	}

	public function test_get_module_infos_filter_does_not_collide_on_prefixes_or_suffixes(): void
	{
		$cache = $this->createMock(cache_driver_interface::class);
		$db = $this->createMock(db_driver_interface::class);

		$finder = $this->createMock(finder::class);
		$finder->method('extension_suffix')->willReturnSelf();
		$finder->method('extension_directory')->willReturnSelf();
		$finder->method('core_path')->willReturnSelf();
		$finder->method('core_prefix')->willReturnSelf();
		$finder->method('get_classes')->willReturn([]);

		$ext_manager = $this->createMock(extension_manager::class);
		$ext_manager->method('get_finder')->willReturn($finder);

		$container = $this->createMock(ContainerInterface::class);
		$collection = new service_collection($container);
		$collection->add('module.acp.php_info');
		$collection->add_service_class('module.acp.php_info', phpbb_test_acp_sample_info_controller::class);
		$collection->add('module.acp.storage');
		$collection->add_service_class('module.acp.storage', phpbb_test_acp_storage_controller::class);
		$collection->add('module.acp.storage_settings');
		$collection->add_service_class('module.acp.storage_settings', phpbb_test_acp_storage_settings_controller::class);
		$collection->add('module.mcp.reports');
		$collection->add_service_class('module.mcp.reports', phpbb_test_mcp_reports_controller::class);
		$collection->add('module.mcp.pm_reports');
		$collection->add_service_class('module.mcp.pm_reports', phpbb_test_mcp_pm_reports_controller::class);

		$manager = new module_manager($cache, $db, $ext_manager, 'phpbb_modules', './', 'php', $collection);

		$this->assertSame(['acp_storage'], array_keys($manager->get_module_infos('acp', 'acp_storage')));
		$this->assertSame(['acp_storage'], array_keys($manager->get_module_infos('acp', 'storage')));
		$this->assertSame(['acp_storage_settings'], array_keys($manager->get_module_infos('acp', 'acp_storage_settings')));
		$this->assertSame(['mcp_reports'], array_keys($manager->get_module_infos('mcp', 'reports')));
		$this->assertSame(['mcp_reports'], array_keys($manager->get_module_infos('mcp', 'mcp_reports')));
		$this->assertSame(['mcp_pm_reports'], array_keys($manager->get_module_infos('mcp', 'pm_reports')));
		$this->assertSame(['acp_php_info'], array_keys($manager->get_module_infos('acp', 'php_info')));
		$this->assertSame([], $manager->get_module_infos('acp', 'info'));
	}
}
