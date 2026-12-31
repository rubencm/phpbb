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

use PHPUnit\Framework\Attributes\DataProvider;

class exception_listener_test extends phpbb_test_case
{
	public static function phpbb_exception_data()
	{
		return array(
			array(
				true,
				new \Exception(),
				array(
					'status_code' => 500,
				),
			),
			array(
				true,
				new \Exception('AJAX_ERROR_TEXT'),
				array(
					'status_code' => 500,
					'content' => 'AJAX_ERROR_TEXT',
				),
			),
			array(
				true,
				new \phpbb\exception\runtime_exception('AJAX_ERROR_TEXT'),
				array(
					'status_code' => 500,
					'content' => 'Something went wrong when processing your request.',
				),
			),
			array(
				true,
				new \Symfony\Component\HttpKernel\Exception\HttpException(404, 'AJAX_ERROR_TEXT'),
				array(
					'status_code' => 404,
					'content' => 'AJAX_ERROR_TEXT',
				),
			),
			array(
				true,
				new \phpbb\exception\http_exception(404, 'AJAX_ERROR_TEXT'),
				array(
					'status_code' => 404,
					'content' => 'Something went wrong when processing your request.',
				),
			),
			array(
				true,
				new \phpbb\exception\http_exception(404, 'CURRENT_TIME', array('today')),
				array(
					'status_code' => 404,
					'content' => 'It is currently today',
				),
			),
		);
	}

	#[DataProvider('phpbb_exception_data')]
	public function test_phpbb_exception($is_ajax, $exception, $expected)
	{
		$request = \Symfony\Component\HttpFoundation\Request::create('test.php', 'GET', array(), array(), array(), $is_ajax ? array('HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest') : array());

		$template = $this->getMockBuilder('\phpbb\template\twig\twig')
			->disableOriginalConstructor()
			->getMock();

		global $phpbb_root_path, $phpEx;

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');

		$exception_listener = new \phpbb\event\kernel_exception_subscriber($template, $lang, $user);

		$event = new \Symfony\Component\HttpKernel\Event\ExceptionEvent($this->createMock('Symfony\Component\HttpKernel\HttpKernelInterface'), $request, \Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST, $exception);
		$exception_listener->on_kernel_exception($event);

		$response = $event->getResponse();

		$this->assertEquals($expected['status_code'], $response->getStatusCode());
		$this->assertEquals($is_ajax, $response instanceof \Symfony\Component\HttpFoundation\JsonResponse);

		if (isset($expected['content']))
		{
			$this->assertStringContainsString($expected['content'], $response->getContent());
		}
	}

	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
	public function test_phpbb_exception_in_admin_uses_controller_helper(): void
	{
		if (!defined('IN_ADMIN'))
		{
			define('IN_ADMIN', true);
		}

		global $phpbb_root_path, $phpEx;

		$request = \Symfony\Component\HttpFoundation\Request::create('adm/index.php', 'GET');
		$template = $this->createMock(\phpbb\template\template::class);
		$template->expects($this->once())
			->method('assign_vars')
			->with($this->callback(function (array $vars) {
				return isset($vars['MESSAGE_TITLE'], $vars['MESSAGE_TEXT'])
					&& str_contains($vars['MESSAGE_TEXT'], 'It is currently today');
			}));

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');
		$user->data['session_admin'] = true;

		$rendered = new \Symfony\Component\HttpFoundation\Response(
			'<html>ACP error</html>',
			403,
			['Referrer-Policy' => 'strict-origin-when-cross-origin']
		);

		$controller_helper = $this->createMock(\phpbb\controller\helper::class);
		$controller_helper->expects($this->once())
			->method('render')
			->with('message_body.html', $lang->lang('INFORMATION'), 403)
			->willReturn($rendered);

		$subscriber = new \phpbb\event\kernel_exception_subscriber($template, $lang, $user, false, $controller_helper);

		$exception = new \phpbb\exception\http_exception(403, 'CURRENT_TIME', ['today'], null, ['X-Test' => '1']);
		$event = new \Symfony\Component\HttpKernel\Event\ExceptionEvent(
			$this->createMock(\Symfony\Component\HttpKernel\HttpKernelInterface::class),
			$request,
			\Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST,
			$exception
		);

		$subscriber->on_kernel_exception($event);

		$response = $event->getResponse();
		$this->assertSame(403, $response->getStatusCode());
		$this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
		$this->assertSame('1', $response->headers->get('X-Test'));
		$this->assertSame('<html>ACP error</html>', $response->getContent());
	}
}
