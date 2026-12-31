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

use phpbb\acp\controller\php_info;
use phpbb\controller\helper;
use phpbb\exception\http_exception;
use phpbb\language\language;
use phpbb\module\module_info;
use phpbb\template\template;
use Symfony\Component\HttpFoundation\Response;

class phpbb_test_acp_php_info_controller extends php_info
{
	/** @var string */
	public $mock_phpinfo = '';

	protected function get_phpinfo(): string
	{
		return $this->mock_phpinfo;
	}
}

class phpbb_acp_controller_php_info_test extends phpbb_test_case
{
	public function test_get_module_info(): void
	{
		$info = php_info::get_module_info();

		$this->assertInstanceOf(module_info::class, $info);
		$this->assertSame('acp', $info->module_class);
		$this->assertSame('acp_php_info', $info->filename);
		$this->assertSame('ACP_PHP_INFO', $info->title);
		$this->assertSame([
			'filename'	=> 'acp_php_info',
			'title'		=> 'ACP_PHP_INFO',
			'modes'		=> [
				'info'	=> [
					'title'	=> 'ACP_PHP_INFO',
					'auth'	=> 'acl_a_phpinfo',
					'cat'	=> ['ACP_GENERAL_TASKS'],
				],
			],
		], $info->to_array());
	}

	public function test_handle_formats_phpinfo_with_image_and_returns_response(): void
	{
		$assigned_value = null;
		$template = $this->createMock(template::class);
		$template->expects($this->once())
			->method('assign_var')
			->with('PHPINFO', $this->callback(
				function ($value) use (&$assigned_value)
				{
					$assigned_value = $value;
					return is_string($value);
				}
			));

		$language = $this->createMock(language::class);
		$language->expects($this->once())
			->method('lang')
			->with('ACP_PHP_INFO')
			->willReturn('PHP information');

		$expected_response = new Response('<html>phpinfo</html>', 200);
		$helper = $this->createMock(helper::class);
		$helper->expects($this->once())
			->method('render')
			->with('acp_php_info.html', 'PHP information')
			->willReturn($expected_response);

		$controller = new phpbb_test_acp_php_info_controller($helper, $language, $template);
		$controller->mock_phpinfo = '<html><body><div class="center">'
			. '<table border="0"><tr class="h"><th>Header</th></tr>'
			. '<tr class="v"><td><a href="https://php.net"><img border="0" src="logo.png" /></a>PHP 8.2</td></tr>'
			. '<tr><td class="e">Directive</td><td class="v"><font color="red">On</font></td></tr>'
			. '</table><div class="ext-note">Nested div</div><hr /><a name="module_Zend Optimizer"></a></div></body></html>';

		$response = $controller->handle('php_info', 'info', 'adm/index.php?i=acp_php_info&amp;mode=info');

		$this->assertSame($expected_response, $response);
		$this->assertNotNull($assigned_value);
		$this->assertStringContainsString('<table>', $assigned_value);
		$this->assertStringNotContainsString('<table border="0">', $assigned_value);
		$this->assertStringContainsString('<table class="type2"><tr><td>PHP 8.2</td><td><a href="https://php.net"><img src="logo.png" /></a></td></tr></table>', $assigned_value);
		$this->assertStringContainsString('class="row1"', $assigned_value);
		$this->assertStringContainsString('class="row2"', $assigned_value);
		$this->assertStringContainsString('<span color="red">On</span>', $assigned_value);
		$this->assertStringContainsString('<div class="ext-note">Nested div</div>', $assigned_value);
		$this->assertStringContainsString('<a name="module_Zend_Optimizer">', $assigned_value);
		$this->assertStringNotContainsString('<hr />', $assigned_value);
		$this->assertStringNotContainsString('<div class="center">', $assigned_value);
	}

	public function test_handle_formats_phpinfo_without_logo_image(): void
	{
		$assigned_value = null;
		$template = $this->createMock(template::class);
		$template->expects($this->once())
			->method('assign_var')
			->with('PHPINFO', $this->callback(
				function ($value) use (&$assigned_value)
				{
					$assigned_value = $value;
					return is_string($value);
				}
			));

		$language = $this->createMock(language::class);
		$language->method('lang')->with('ACP_PHP_INFO')->willReturn('PHP information');

		$expected_response = new Response('<html>phpinfo</html>', 200);
		$helper = $this->createMock(helper::class);
		$helper->expects($this->once())
			->method('render')
			->with('acp_php_info.html', 'PHP information')
			->willReturn($expected_response);

		$controller = new phpbb_test_acp_php_info_controller($helper, $language, $template);
		$controller->mock_phpinfo = '<html><body><table width="600"><tr class="v"><td>PHP 8.2</td></tr></table></body></html>';

		$response = $controller->handle('php_info', 'info', 'adm/index.php?i=acp_php_info&amp;mode=info');

		$this->assertSame($expected_response, $response);
		$this->assertSame('<table><tr class="row1"><td><table class="type2"><tr><td>PHP 8.2</td></tr></table></td></tr></table>', $assigned_value);
	}

	public function test_handle_does_not_scramble_cells_when_later_table_has_logo(): void
	{
		$assigned_value = null;
		$template = $this->createMock(template::class);
		$template->expects($this->once())
			->method('assign_var')
			->with('PHPINFO', $this->callback(
				function ($value) use (&$assigned_value)
				{
					$assigned_value = $value;
					return is_string($value);
				}
			));

		$language = $this->createMock(language::class);
		$language->method('lang')->with('ACP_PHP_INFO')->willReturn('PHP information');

		$helper = $this->createMock(helper::class);
		$helper->method('render')->willReturn(new Response('ok', 200));

		$controller = new phpbb_test_acp_php_info_controller($helper, $language, $template);
		$controller->mock_phpinfo = '<html><body>'
			. '<table><tr class="v"><td>Zend Engine v4.2</td></tr></table>'
			. '<h2>Extension</h2>'
			. '<table><tr class="v"><td><a href="https://example.org"><img src="ext.png" /></a>Ext v1.0</td></tr></table>'
			. '</body></html>';

		$controller->handle('php_info', 'info', 'adm/index.php?i=acp_php_info&amp;mode=info');

		$this->assertNotNull($assigned_value);
		$this->assertStringContainsString(
			'<table><tr class="row1"><td><table class="type2"><tr><td>Zend Engine v4.2</td></tr></table></td></tr></table>'
			. '<h2>Extension</h2>'
			. '<table><tr class="row1"><td><table class="type2"><tr><td>Ext v1.0</td><td><a href="https://example.org"><img src="ext.png" /></a></td></tr></table></td></tr></table>',
			$assigned_value
		);
	}

	public function test_get_phpinfo_captures_output_without_leaking_output_buffer(): void
	{
		if (!function_exists('phpinfo'))
		{
			$this->markTestSkipped('phpinfo() is disabled in this environment.');
		}

		$helper = $this->createMock(helper::class);
		$language = $this->createMock(language::class);
		$template = $this->createMock(template::class);

		$controller = new php_info($helper, $language, $template);
		$method = new ReflectionMethod($controller, 'get_phpinfo');
		$ob_level_before = ob_get_level();

		$raw_phpinfo = $method->invoke($controller);

		$this->assertSame($ob_level_before, ob_get_level());
		$this->assertIsString($raw_phpinfo);
		$this->assertNotEmpty($raw_phpinfo);
		$this->assertStringContainsString('PHP Version', $raw_phpinfo);
	}

	public function test_handle_throws_http_exception_on_invalid_mode(): void
	{
		$helper = $this->createMock(helper::class);
		$language = $this->createMock(language::class);
		$template = $this->createMock(template::class);
		$controller = new phpbb_test_acp_php_info_controller($helper, $language, $template);

		try
		{
			$controller->handle('php_info', 'unknown', 'adm/index.php?i=acp_php_info&amp;mode=unknown');
			$this->fail('Expected http_exception to be thrown.');
		}
		catch (http_exception $e)
		{
			$this->assertSame(Response::HTTP_BAD_REQUEST, $e->getStatusCode());
			$this->assertSame('NO_MODE', $e->getMessage());
		}
	}

	public function test_handle_throws_http_exception_when_phpinfo_unavailable(): void
	{
		$helper = $this->createMock(helper::class);
		$language = $this->createMock(language::class);
		$template = $this->createMock(template::class);
		$controller = new phpbb_test_acp_php_info_controller($helper, $language, $template);
		$controller->mock_phpinfo = '';

		try
		{
			$controller->handle('php_info', 'info', 'adm/index.php?i=acp_php_info&amp;mode=info');
			$this->fail('Expected http_exception to be thrown.');
		}
		catch (http_exception $e)
		{
			$this->assertSame(Response::HTTP_OK, $e->getStatusCode());
			$this->assertSame('NO_PHPINFO_AVAILABLE', $e->getMessage());
		}
	}
}
