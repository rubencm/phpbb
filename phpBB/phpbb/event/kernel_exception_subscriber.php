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

namespace phpbb\event;

use phpbb\controller\helper as controller_helper;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

class kernel_exception_subscriber implements EventSubscriberInterface
{
	/**
	 * Set to true to show full exception messages
	 *
	 * @var bool
	 */
	protected $debug;

	/**
	* Template object
	*
	* @var \phpbb\template\template
	*/
	protected $template;

	/**
	* Language object
	*
	* @var \phpbb\language\language
	*/
	protected $language;

	/**
	* User object
	*
	* @var \phpbb\user
	*/
	protected $user;

	/** @var \phpbb\request\type_cast_helper */
	protected $type_caster;

	/** @var controller_helper|null */
	protected $controller_helper;

	/**
	 * Construct method
	 *
	 * @param \phpbb\template\template	$template			Template object
	 * @param \phpbb\language\language	$language			Language object
	 * @param \phpbb\user				$user				User object
	 * @param bool						$debug				Set to true to show full exception messages
	 * @param controller_helper|null	$controller_helper	Optional controller helper for ACP rendering
	 */
	public function __construct(
		\phpbb\template\template $template,
		\phpbb\language\language $language,
		\phpbb\user $user,
		$debug = false,
		controller_helper|null $controller_helper = null
	)
	{
		$this->debug = $debug || defined('DEBUG');
		$this->template = $template;
		$this->language = $language;
		$this->user = $user;
		$this->type_caster = new \phpbb\request\type_cast_helper();
		$this->controller_helper = $controller_helper;
	}

	/**
	* This listener is run when the KernelEvents::EXCEPTION event is triggered
	*
	* @param ExceptionEvent $event
	* @return void
	*/
	public function on_kernel_exception(ExceptionEvent $event)
	{
		$exception = $event->getThrowable();

		$message = $exception->getMessage();
		$this->type_caster->set_var($message, $message, 'string', true, false);

		if ($exception instanceof \phpbb\exception\exception_interface)
		{
			$message = $this->language->lang_array($message, $exception->get_parameters());
		}
		else if (!$this->debug && $exception instanceof NotFoundHttpException)
		{
			$message = $this->language->lang('PAGE_NOT_FOUND');
		}

		// Do not update user session page if it does not exist
		if ($exception instanceof NotFoundHttpException)
		{
			$this->user->update_session_page = false;
		}

		// Show <strong> text in bold
		$message = preg_replace('#&lt;(/?strong)&gt;#i', '<$1>', $message);

		$status_code = ($exception instanceof HttpExceptionInterface) ? $exception->getStatusCode() : 500;

		if (!$event->getRequest()->isXmlHttpRequest())
		{
			$is_admin = defined('IN_ADMIN') && !empty($this->user->data['session_admin']);

			$this->template->assign_vars([
				'MESSAGE_TITLE'	=> $this->language->lang('INFORMATION'),
				'MESSAGE_TEXT'	=> $message,
			]);

			if ($is_admin && $this->controller_helper !== null)
			{
				$response = $this->controller_helper->render('message_body.html', $this->language->lang('INFORMATION'), $status_code);
			}
			else if ($is_admin)
			{
				$headers = adm_page_header($this->language->lang('INFORMATION'), false);
				$this->template->set_filenames([
					'body'	=> 'message_body.html',
				]);
				adm_page_footer(true, false, false);

				$response = new Response((string) $this->template->assign_display('body'), $status_code, $headers);
			}
			else
			{
				page_header($this->language->lang('INFORMATION'));
				$this->template->set_filenames([
					'body'	=> 'message_body.html',
				]);
				page_footer(true, false, false);

				$response = new Response((string) $this->template->assign_display('body'), $status_code);
			}
		}
		else
		{
			$data = array();

			if (!empty($message))
			{
				$data['message'] = $message;
			}

			if ($this->debug)
			{
				$data['trace'] = $exception->getTrace();
			}

			$response = new JsonResponse($data, 500);
		}

		if ($exception instanceof HttpExceptionInterface)
		{
			$response->setStatusCode($exception->getStatusCode());
			$response->headers->add($exception->getHeaders());
		}

		$event->setResponse($response);
	}

	public static function getSubscribedEvents(): array
	{
		return array(
			KernelEvents::EXCEPTION		=> 'on_kernel_exception',
		);
	}
}
