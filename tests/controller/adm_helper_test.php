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

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use phpbb\auth\auth;
use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\cron\manager as cron_manager;
use phpbb\db\driver\driver_interface;
use phpbb\event\dispatcher;
use phpbb\exception\http_exception;
use phpbb\language\language;
use phpbb\language\language_file_loader;
use phpbb\request\request_interface;
use phpbb\routing\helper as routing_helper;
use phpbb\symfony_request;
use phpbb\template\template;
use phpbb\user;

class phpbb_controller_adm_helper_test extends phpbb_test_case
{
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function test_display_adm_header_assigns_vars_and_returns_modified_headers(): void
	{
		global $phpbb_dispatcher, $user;

		$previous_dispatcher = $phpbb_dispatcher ?? null;
		$previous_user = $user ?? null;

		$assigned_vars = [];
		$template = $this->createMock(template::class);
		$template->expects($this->once())
			->method('assign_vars')
			->willReturnCallback(function (array $vars) use (&$assigned_vars) {
				$assigned_vars = $vars;
			});

		$language = $this->createMock(language::class);
		$language->method('lang')->willReturnCallback(function ($key) {
			return $key === 'DIRECTION' ? 'ltr' : $key;
		});

		$mock_user = $this->createMock(user::class);
		$mock_user->data = [
			'user_id'			=> 2,
			'username'			=> 'admin',
			'user_form_salt'	=> 'salt',
		];
		$mock_user->session_id = 'test_sid';
		$mock_user->expects($this->once())->method('update_session_infos');

		$dispatcher = $this->createMock(dispatcher::class);
		$dispatcher->method('trigger_event')->willReturnCallback(function (string $event_name, array $data) {
			if ($event_name === 'core.adm_page_header_after')
			{
				$data['http_headers']['X-Custom-ACP'] = '1';
			}
			return $data;
		});

		$phpbb_dispatcher = $dispatcher;
		$user = $mock_user;

		try
		{
			$config = new config([
				'gzip_compress'			=> 0,
				'smilies_path'			=> 'images/smilies',
				'avatar_gallery_path'	=> 'images/avatars/gallery',
				'icons_path'			=> 'images/icons',
				'ranks_path'			=> 'images/ranks',
				'upload_path'			=> 'files',
				'allow_cdn'				=> 0,
				'assets_version'		=> 1,
				'version'				=> PHPBB_VERSION,
			]);

			$helper = new helper(
				$this->createMock(auth::class),
				$this->createMock(cache_interface::class),
				$config,
				$this->createMock(cron_manager::class),
				$this->createMock(driver_interface::class),
				$dispatcher,
				$language,
				$this->createMock(request_interface::class),
				$this->createMock(routing_helper::class),
				$this->createMock(symfony_request::class),
				$template,
				$mock_user,
				'./../',
				'adm/',
				'php'
			);

			$headers = $helper->display_adm_header('PHP information', false, '?sid=test_sid', 'test_sid', false);

			$this->assertSame('PHP information', $assigned_vars['PAGE_TITLE']);
			$this->assertSame('admin', $assigned_vars['USERNAME']);
			$this->assertSame('?sid=test_sid', $assigned_vars['SID']);
			$this->assertSame('test_sid', $assigned_vars['_SID']);
			$this->assertSame('./../', $assigned_vars['ROOT_PATH']);
			$this->assertSame('./../adm/', $assigned_vars['ADMIN_ROOT_PATH']);
			$this->assertFalse($assigned_vars['CONTAINER_EXCEPTION']);
			$this->assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy']);
			$this->assertSame('1', $headers['X-Custom-ACP']);

			// Repeat call after HEADER_INC retains ACP headers when $send_headers is false
			$repeat_headers = $helper->display_adm_header('Ignored', false);
			$this->assertSame('strict-origin-when-cross-origin', $repeat_headers['Referrer-Policy']);
		}
		finally
		{
			$phpbb_dispatcher = $previous_dispatcher;
			$user = $previous_user;
		}
	}

	public function test_render_exception_html_escapes_untrusted_message(): void
	{
		global $phpbb_root_path, $phpEx;

		$request = $this->createMock(request_interface::class);
		$request->method('is_ajax')->willReturn(true);

		$lang = new language(new language_file_loader($phpbb_root_path, $phpEx));
		$mock_user = new user($lang, '\phpbb\datetime');

		$helper = new helper(
			$this->createMock(auth::class),
			$this->createMock(cache_interface::class),
			new config([]),
			$this->createMock(cron_manager::class),
			$this->createMock(driver_interface::class),
			$this->createMock(dispatcher::class),
			$lang,
			$request,
			$this->createMock(routing_helper::class),
			$this->createMock(symfony_request::class),
			$this->createMock(template::class),
			$mock_user,
			$phpbb_root_path,
			'adm/',
			$phpEx
		);

		$exception = new http_exception(400, '<script>alert(1)</script><strong>bold</strong>', [], null, ['X-Err' => '1']);
		$response = $helper->render_exception($exception);

		$this->assertSame(400, $response->getStatusCode());
		$this->assertSame('1', $response->headers->get('X-Err'));
		$payload = json_decode((string) $response->getContent(), true);
		$this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;<strong>bold</strong>', $payload['message']);
	}
}
