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

use phpbb\di\service_collection;
use phpbb\language\language;
use phpbb\module\controller_interface;
use phpbb\module\module_info;
use phpbb\module\module_mode;
use phpbb\module\runner;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__ . '/../../phpBB/includes/functions_module.php';

class phpbb_test_stateless_ucp_sample
{
	public $parent;
	public $u_action = '';
	public $module_path = '';
	public $called_with = [];
	public $parent_module_during_main = null;

	public function __construct($parent)
	{
		$this->parent = $parent;
	}

	public function main($id, $mode): void
	{
		$this->called_with = [$id, $mode];
		if (is_object($this->parent) && isset($this->parent->module))
		{
			$this->parent_module_during_main = $this->parent->module;
		}
	}
}

class phpbb_test_stateless_controller_sample implements controller_interface
{
	public $called_with = [];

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
		$this->called_with = [$id, $mode, $u_action];

		return new Response("rendered:{$id}:{$mode}", 200);
	}
}

class phpbb_module_runner_test extends phpbb_test_case
{
	public function test_run_instantiates_configures_and_executes_module(): void
	{
		global $phpbb_dispatcher;

		$previous_dispatcher = $phpbb_dispatcher ?? null;
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		try
		{
			$language = $this->createMock(language::class);
			$request = $this->createMock(request_interface::class);
			$request->method('variable')->willReturn('');
			$template = $this->createMock(template::class);

			$user = $this->createMock(user::class);
			$user->page = [
				'page_dir'	=> '',
				'page_name'	=> 'ucp.php',
			];

			$runner = new runner($language, $request, $template, $user, './', 'adm/', 'php');

			$this->assertSame('acp_board', $runner->resolve_module_name('acp', 'board'));
			$this->assertSame('acp_board', $runner->resolve_module_name('acp', 'acp_board'));

			$active_row = [
				'id'			=> 10,
				'parent'		=> 1,
				'is_duplicate'	=> false,
				'url_extra'		=> 'extra=1',
			];

			$parent = new stdClass();
			$instance = $runner->run(
				'ucp',
				'./includes/',
				'phpbb_test_stateless_ucp_sample',
				'front',
				$active_row,
				$parent,
				'ucp.php'
			);

			$this->assertInstanceOf(phpbb_test_stateless_ucp_sample::class, $instance);
			$this->assertSame($parent, $instance->parent);
			$this->assertSame('./includes/ucp/', $instance->module_path);
			$this->assertStringStartsWith('ucp.php?i=phpbb_test_stateless_ucp_sample', $instance->u_action);
			$this->assertStringContainsString('mode=front', $instance->u_action);
			$this->assertStringContainsString('&amp;extra=1', $instance->u_action);
			$this->assertSame(['phpbb_test_stateless_ucp_sample', 'front'], $instance->called_with);
		}
		finally
		{
			$phpbb_dispatcher = $previous_dispatcher;
		}
	}

	public function test_p_master_load_sets_module_property_before_executing_main(): void
	{
		global $phpbb_container, $phpbb_dispatcher, $phpbb_root_path;

		$previous_container = $phpbb_container ?? null;
		$previous_dispatcher = $phpbb_dispatcher ?? null;
		$previous_root_path = $phpbb_root_path ?? null;
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$phpbb_root_path = __DIR__ . '/../../phpBB/';

		try
		{
			$language = $this->createMock(language::class);
			$request = $this->createMock(request_interface::class);
			$request->method('variable')->willReturn('');
			$template = $this->createMock(template::class);
			$user = $this->createMock(user::class);
			$user->page = ['page_dir' => '', 'page_name' => 'ucp.php'];

			$runner = new runner($language, $request, $template, $user, './', 'adm/', 'php');

			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->with('module.runner')->willReturn($runner);
			$phpbb_container = $container;

			$master = new p_master();
			$master->load('ucp', 'phpbb_test_stateless_ucp_sample', 'direct');

			$this->assertInstanceOf(phpbb_test_stateless_ucp_sample::class, $master->module);
			$this->assertSame($master->module, $master->module->parent_module_during_main);
		}
		finally
		{
			$phpbb_container = $previous_container;
			$phpbb_dispatcher = $previous_dispatcher;
			$phpbb_root_path = $previous_root_path;
		}
	}

	public function test_run_resolves_and_executes_di_controller_collection(): void
	{
		global $phpbb_dispatcher;

		$previous_dispatcher = $phpbb_dispatcher ?? null;
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		try
		{
			$language = $this->createMock(language::class);
			$request = $this->createMock(request_interface::class);
			$request->method('variable')->willReturn('');
			$template = $this->createMock(template::class);
			$user = $this->createMock(user::class);
			$user->page = ['page_dir' => '', 'page_name' => 'adm/index.php'];

			$controller = new phpbb_test_stateless_controller_sample();
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->with('vendor.ext.acp.php_info')->willReturn($controller);

			$collection = new service_collection($container);
			$collection->add('vendor.ext.acp.php_info');
			$collection->add_service_class('vendor.ext.acp.php_info', phpbb_test_stateless_controller_sample::class);

			$runner = new runner($language, $request, $template, $user, './', 'adm/', 'php', $collection);

			$response = $runner->run('acp', './nonexistent/', 'acp_php_info', 'info', null, null, 'adm/index.php');

			$this->assertInstanceOf(Response::class, $response);
			$this->assertSame('rendered:php_info:info', $response->getContent());
			$this->assertSame('php_info', $controller->called_with[0]);
			$this->assertSame('info', $controller->called_with[1]);
			$this->assertStringStartsWith('adm/index.php?i=acp_php_info', $controller->called_with[2]);
		}
		finally
		{
			$phpbb_dispatcher = $previous_dispatcher;
		}
	}

	public function test_is_controller_checks_panel_without_instantiating(): void
	{
		$language = $this->createMock(language::class);
		$request = $this->createMock(request_interface::class);
		$template = $this->createMock(template::class);
		$user = $this->createMock(user::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$collection = new service_collection($container);
		$collection->add('module.acp.php_info');
		$collection->add_service_class('module.acp.php_info', phpbb_test_stateless_controller_sample::class);
		$collection->add('module.mcp.legacy');
		$collection->add_service_class('module.mcp.legacy', phpbb_test_stateless_ucp_sample::class);

		$runner = new runner($language, $request, $template, $user, './', 'adm/', 'php', $collection);

		$this->assertTrue($runner->is_controller('acp', 'acp_php_info'));
		$this->assertTrue($runner->is_controller('acp', '\\' . phpbb_test_stateless_controller_sample::class));
		// ACP controller must not resolve in MCP or UCP
		$this->assertFalse($runner->is_controller('mcp', '\\' . phpbb_test_stateless_controller_sample::class));
		$this->assertFalse($runner->is_controller('ucp', 'module.acp.php_info'));
		$this->assertFalse($runner->is_controller('mcp', 'mcp_legacy'));
		$this->assertFalse($runner->is_controller('mcp', 'mcp_missing'));
	}
}
