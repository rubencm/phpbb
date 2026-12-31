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

namespace phpbb\controller;

use phpbb\auth\auth;
use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\config\config;
use phpbb\cron\manager;
use phpbb\db\driver\driver_interface;
use phpbb\event\dispatcher;
use phpbb\exception\exception_interface;
use phpbb\language\language;
use phpbb\request\request_interface;
use phpbb\request\type_cast_helper;
use phpbb\routing\helper as routing_helper;
use phpbb\symfony_request;
use phpbb\template\template;
use phpbb\user;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
* Controller helper class, contains methods that do things for controllers
*/
class helper
{
	/** @var auth */
	protected $auth;

	/** @var cache_interface */
	protected $cache;

	/** @var config */
	protected $config;

	/** @var manager */
	protected $cron_manager;

	/** @var driver_interface */
	protected $db;

	/** @var dispatcher */
	protected $dispatcher;

	/** @var language */
	protected $language;

	/** @var request_interface */
	protected $request;

	/** @var routing_helper */
	protected $routing_helper;

	/** @var symfony_request */
	protected $symfony_request;

	/** @var template */
	protected $template;

	/** @var user */
	protected $user;

	/** @var string */
	protected $root_path;

	/** @var string */
	protected $admin_path;

	/** @var string */
	protected $php_ext;

	/** @var bool */
	protected $sql_explain;

	/** @var array<string, string>|null */
	protected $adm_http_headers = null;

	/**
	 * Constructor
	 *
	 * @param auth $auth Auth object
	 * @param cache_interface $cache
	 * @param config $config Config object
	 * @param manager $cron_manager
	 * @param driver_interface $db DBAL object
	 * @param dispatcher $dispatcher
	 * @param language $language
	 * @param request_interface $request phpBB request object
	 * @param routing_helper $routing_helper Helper to generate the routes
	 * @param symfony_request $symfony_request Symfony Request object
	 * @param template $template Template object
	 * @param user $user User object
	 * @param string $root_path phpBB root path
	 * @param string $admin_path Admin path
	 * @param string $php_ext PHP extension
	 * @param bool $sql_explain Flag whether to display sql explain
	 */
	public function __construct(auth $auth, cache_interface $cache, config $config, manager $cron_manager,
								driver_interface $db, dispatcher $dispatcher, language $language,
								request_interface $request, routing_helper $routing_helper,
								symfony_request $symfony_request, template $template, user $user, $root_path,
								$admin_path, $php_ext, $sql_explain = false)
	{
		$this->auth = $auth;
		$this->cache = $cache;
		$this->cron_manager = $cron_manager;
		$this->db = $db;
		$this->dispatcher = $dispatcher;
		$this->language = $language;
		$this->template = $template;
		$this->user = $user;
		$this->config = $config;
		$this->symfony_request = $symfony_request;
		$this->request = $request;
		$this->routing_helper = $routing_helper;
		$this->root_path = $root_path;
		$this->admin_path = defined('PHPBB_ADMIN_PATH') ? PHPBB_ADMIN_PATH : $root_path . $admin_path;
		$this->php_ext = $php_ext;
		$this->sql_explain = $sql_explain;
	}

	/**
	* Automate setting up the page and creating the response object.
	*
	* @param string $template_file The template handle to render
	* @param string $page_title The title of the page to output
	* @param int $status_code The status code to be sent to the page header
	* @param bool $display_online_list Do we display online users list
	* @param int $item_id Restrict online users to item id
	* @param string $item Restrict online users to a certain session item, e.g. forum for session_forum_id
	* @param bool $send_headers Whether headers should be sent by page_header(). Defaults to false for controllers.
	*
	* @return Response object containing rendered page
	*/
	public function render($template_file, $page_title = '', $status_code = 200, $display_online_list = false, $item_id = 0, $item = 'forum', $send_headers = false)
	{
		if (defined('IN_ADMIN') && !empty($this->user->data['session_admin']))
		{
			global $SID, $_SID, $phpbb_container;

			$container_exception = ($phpbb_container !== null && $phpbb_container->hasParameter('container_exception'))
				? $phpbb_container->getParameter('container_exception')
				: false;

			$headers = $this->display_adm_header(
				(string) $page_title,
				(bool) $send_headers,
				(string) ($SID ?? ''),
				(string) ($_SID ?? ''),
				$container_exception
			);

			$this->template->set_filenames([
				'body'	=> $template_file,
			]);

			$copyright_html = true;
			$adm_page_footer_override = false;

			/**
			 * Execute code and/or overwrite adm_page_footer()
			 *
			 * @event core.adm_page_footer
			 * @var	bool	copyright_html				Shall we display the copyright?
			 * @var	bool	adm_page_footer_override	Shall we return instead of
			 *											running the rest of adm_page_footer()
			 * @since 3.1.0-a1
			 * @changed 4.0.0-a3 Added to controller helper render() method for backwards compatibility
			 */
			$vars = ['copyright_html', 'adm_page_footer_override'];
			extract($this->dispatcher->trigger_event('core.adm_page_footer', compact($vars)));

			if (!$adm_page_footer_override)
			{
				$this->display_adm_footer($copyright_html);
			}

			$response = new Response((string) $this->template->assign_display('body'), $status_code, $headers);
		}
		else
		{
			page_header($page_title, $display_online_list, $item_id, $item, $send_headers);

			$this->template->set_filenames([
				'body'	=> $template_file,
			]);

			$run_cron = true;
			$page_footer_override = false;

			/**
			 * Execute code and/or overwrite page_footer()
			 *
			 * @event core.page_footer
			 * @var	bool	run_cron				Shall we run cron tasks
			 * @var	bool	page_footer_override	Shall we skip displaying the page footer
			 * @since 3.1.0-a1
			 * @changed 3.3.1-RC1 Added to controller helper render() method for backwards compatibility
			 */
			$vars = ['run_cron', 'page_footer_override'];
			extract($this->dispatcher->trigger_event('core.page_footer', compact($vars)));

			if (!$page_footer_override)
			{
				$this->display_footer($run_cron);
			}

			$headers = !empty($this->user->data['is_bot']) ? ['X-PHPBB-IS-BOT' => 'yes'] : [];

			$display_template = true;
			$exit_handler = true; // not used

			/**
			 * Execute code and/or modify output before displaying the template.
			 *
			 * @event core.page_footer_after
			 * @var	bool display_template	Whether or not to display the template
			 * @var	bool exit_handler		Whether or not to run the exit_handler() (no effect on controller pages)
			 *
			 * @since 3.1.0-RC5
			 * @changed 3.3.1-RC1 Added to controller helper render() method for backwards compatibility
			 */
			$vars = ['display_template', 'exit_handler'];
			extract($this->dispatcher->trigger_event('core.page_footer_after', compact($vars)));

			$response = new Response($display_template ? (string) $this->template->assign_display('body') : '', $status_code, $headers);
		}

		/**
		 * Modify response before output
		 *
		 * @event core.controller_helper_render_response
		 * @var	Response response	Symfony response object
		 *
		 * @since 3.3.1-RC1
		 */
		$vars = ['response'];
		extract($this->dispatcher->trigger_event('core.controller_helper_render_response', compact($vars)));

		return $response;
	}

	/**
	* Generate a URL to a route
	*
	* @param string	$route		Name of the route to travel
	* @param array	$params		String or array of additional url parameters
	* @param bool	$is_amp		Is url using &amp; (true) or & (false)
	* @param string|bool		$session_id	Possibility to use a custom session id instead of the global one
	* @param int	$reference_type	The type of reference to be generated (one of the constants)
	* @return string The URL already passed through append_sid()
	*/
	public function route($route, array $params = array(), $is_amp = true, $session_id = false, $reference_type = UrlGeneratorInterface::ABSOLUTE_PATH)
	{
		return $this->routing_helper->route($route, $params, $is_amp, $session_id, $reference_type);
	}

	/**
	* Output an error, effectively the same thing as trigger_error
	*
	* @param string $message The error message
	* @param int $code The error code (e.g. 404, 500, 503, etc.)
	* @return Response A Response instance
	*
	* @deprecated 3.1.3 (To be removed: 4.0.0) Use exceptions instead.
	*/
	public function error($message, $code = 500)
	{
		return $this->message($message, array(), 'INFORMATION', $code);
	}

	/**
	 * Output a message
	 *
	 * In case of an error, please throw an exception instead
	 *
	 * @param string $message The message to display (must be a language variable)
	 * @param array $parameters The parameters to use with the language var
	 * @param string $title Title for the message (must be a language variable)
	 * @param int $code The HTTP status code (e.g. 404, 500, 503, etc.)
	 * @return Response A Response instance
	 */
	public function message($message, array $parameters = array(), $title = 'INFORMATION', $code = 200)
	{
		array_unshift($parameters, $message);
		$message_text = call_user_func_array(array($this->language, 'lang'), $parameters);
		$message_title = $this->language->lang($title);

		if ($this->request->is_ajax())
		{
			global $refresh_data;

			return new JsonResponse(
				array(
					'MESSAGE_TITLE'		=> $message_title,
					'MESSAGE_TEXT'		=> $message_text,
					'S_USER_WARNING'	=> false,
					'S_USER_NOTICE'		=> false,
					'REFRESH_DATA'		=> (!empty($refresh_data)) ? $refresh_data : null
				),
				$code
			);
		}

		$this->template->assign_vars(array(
			'MESSAGE_TEXT'	=> $message_text,
			'MESSAGE_TITLE'	=> $message_title,
		));

		return $this->render('message_body.html', $message_title, $code);
	}

	/**
	 * Render a translated, HTML-escaped error response for a thrown exception.
	 *
	 * @param \Throwable	$exception
	 *
	 * @return Response
	 */
	public function render_exception(\Throwable $exception): Response
	{
		$message = $exception->getMessage();
		$type_caster = new type_cast_helper();
		$type_caster->set_var($message, $message, 'string', true, false);

		if ($exception instanceof exception_interface)
		{
			$message = $this->language->lang_array($message, $exception->get_parameters());
		}

		$message = (string) preg_replace('#&lt;(/?strong)&gt;#i', '<$1>', $message);
		$status_code = ($exception instanceof HttpExceptionInterface)
			? $exception->getStatusCode()
			: Response::HTTP_INTERNAL_SERVER_ERROR;

		if ($this->request->is_ajax())
		{
			$response = new JsonResponse($message !== '' ? ['message' => $message] : [], $status_code);
		}
		else
		{
			$title = $this->language->lang('INFORMATION');
			$this->template->assign_vars([
				'MESSAGE_TITLE'	=> $title,
				'MESSAGE_TEXT'	=> $message,
			]);
			$response = $this->render('message_body.html', $title, $status_code);
		}

		if ($exception instanceof HttpExceptionInterface)
		{
			$response->headers->add($exception->getHeaders());
		}

		return $response;
	}

	/**
	 * Assigns automatic refresh time meta tag in template
	 *
	 * @param	int		$time	time in seconds, when redirection should occur
	 * @param	string	$url	the URL where the user should be redirected
	 * @return	void
	 */
	public function assign_meta_refresh_var($time, $url)
	{
		$this->template->assign_vars(array(
			'META' => '<meta http-equiv="refresh" content="' . $time . '; url=' . $url . '" />',
		));
	}

	/**
	* Return the current url
	*
	* @return string
	*/
	public function get_current_url()
	{
		return generate_board_url(true) . $this->request->escape($this->symfony_request->getRequestUri(), true);
	}

	/**
	 * Handle display actions for footer, e.g. SQL report and credit line
	 *
	 * @param bool $run_cron Flag whether cron should be run
	 *
	 * @return void
	 */
	public function display_footer($run_cron = true)
	{
		$this->display_sql_report();

		$this->template->assign_vars([
				'DEBUG_OUTPUT'			=> phpbb_generate_debug_output($this->db, $this->config, $this->auth, $this->user, $this->dispatcher),
				'TRANSLATION_INFO'		=> $this->language->is_set('TRANSLATION_INFO') ? $this->language->lang('TRANSLATION_INFO') : '',
				'CREDIT_LINE'			=> $this->language->lang('POWERED_BY', '<a href="https://www.phpbb.com/">phpBB</a>&reg; Forum Software &copy; phpBB Limited'),

				'U_ACP'					=> ($this->auth->acl_get('a_') && !empty($this->user->data['is_registered'])) ? append_sid("{$this->admin_path}index.{$this->php_ext}") : '',
		]);

		if ($run_cron)
		{
			$this->set_cron_task();
		}
	}

	/**
	 * Handle display actions for ACP header, assigning template variables and HTTP headers.
	 *
	 * @param string	$page_title				Page title
	 * @param bool		$send_headers			Whether HTTP headers should be sent directly via header()
	 * @param string	$sid					Query-formatted session ID
	 * @param string	$_sid					Raw session ID
	 * @param mixed		$container_exception	Container compilation exception or false
	 *
	 * @return array<string, string>
	 */
	public function display_adm_header(
		string $page_title,
		bool $send_headers = true,
		string $sid = '',
		string $_sid = '',
		mixed $container_exception = false
	): array
	{
		$default_headers = [
			'Content-type'		=> 'text/html; charset=UTF-8',
			'Cache-Control'		=> 'private, no-cache="set-cookie"',
			'Expires'			=> gmdate('D, d M Y H:i:s', time()) . ' GMT',
			'Referrer-Policy'	=> 'strict-origin-when-cross-origin',
		];

		if (defined('HEADER_INC'))
		{
			return $send_headers ? [] : ($this->adm_http_headers ?? $default_headers);
		}

		define('HEADER_INC', true);
		$this->adm_http_headers = $default_headers;

		// A listener can set this variable to `true` when it overrides this function
		$adm_page_header_override = false;

		/**
		 * Execute code and/or overwrite adm_page_header()
		 *
		 * @event core.adm_page_header
		 * @var	string	page_title					Page title
		 * @var	bool	adm_page_header_override	Shall we return instead of
		 *											running the rest of adm_page_header()
		 * @since 3.1.0-a1
		 * @changed 4.0.0-a3 Moved to controller helper display_adm_header() method
		 */
		$vars = ['page_title', 'adm_page_header_override'];
		extract($this->dispatcher->trigger_event('core.adm_page_header', compact($vars)));

		if ($adm_page_header_override)
		{
			return $send_headers ? [] : $this->adm_http_headers;
		}

		$this->user->update_session_infos();

		// gzip_compression
		if ($this->config['gzip_compress'])
		{
			if (@extension_loaded('zlib') && !headers_sent() && ob_get_level() <= 1 && ob_get_length() == 0)
			{
				ob_start('ob_gzhandler');
			}
		}

		$phpbb_version_parts = explode('.', PHPBB_VERSION, 3);
		$phpbb_major = $phpbb_version_parts[0] . '.' . $phpbb_version_parts[1];

		$this->template->assign_vars([
			'PAGE_TITLE'			=> $page_title,
			'USERNAME'				=> $this->user->data['username'],

			'SID'					=> $sid,
			'_SID'					=> $_sid,
			'SESSION_ID'			=> $this->user->session_id,
			'ROOT_PATH'				=> $this->root_path,
			'ADMIN_ROOT_PATH'		=> $this->admin_path,
			'PHPBB_VERSION'			=> PHPBB_VERSION,
			'PHPBB_MAJOR'			=> $phpbb_major,

			'U_LOGOUT'				=> append_sid("{$this->root_path}ucp.{$this->php_ext}", 'mode=logout&amp;hash=' . generate_link_hash('ucp_logout')),
			'U_ADM_LOGOUT'			=> append_sid("{$this->admin_path}index.{$this->php_ext}", 'action=admlogout&amp;hash=' . generate_link_hash('acp_logout')),
			'U_ADM_INDEX'			=> append_sid("{$this->admin_path}index.{$this->php_ext}"),
			'U_INDEX'				=> append_sid("{$this->root_path}index.{$this->php_ext}"),

			'T_IMAGES_PATH'			=> "{$this->root_path}images/",
			'T_SMILIES_PATH'		=> "{$this->root_path}{$this->config['smilies_path']}/",
			'T_AVATAR_GALLERY_PATH'	=> "{$this->root_path}{$this->config['avatar_gallery_path']}/",
			'T_ICONS_PATH'			=> "{$this->root_path}{$this->config['icons_path']}/",
			'T_RANKS_PATH'			=> "{$this->root_path}{$this->config['ranks_path']}/",
			'T_UPLOAD_PATH'			=> "{$this->root_path}{$this->config['upload_path']}/",

			'T_FONT_AWESOME_LINK'	=> !empty($this->config['allow_cdn']) && !empty($this->config['load_font_awesome_url']) ? $this->config['load_font_awesome_url'] : "{$this->root_path}assets/css/font-awesome.min.css?assets_version=" . $this->config['assets_version'],

			'T_ASSETS_VERSION'		=> $this->config['assets_version'],
			'T_ASSETS_PATH'			=> "{$this->root_path}assets",

			'ICON_MOVE_UP'				=> '<i class="acp-icon acp-icon-move-up fa-arrow-circle-up fa-fw fas" title="' . $this->language->lang('MOVE_UP') . '"></i>',
			'ICON_MOVE_UP_DISABLED'		=> '<i class="acp-icon acp-icon-disabled fa-arrow-circle-up fa-fw fas" title="' . $this->language->lang('MOVE_UP') . '"></i>',
			'ICON_MOVE_DOWN'			=> '<i class="acp-icon acp-icon-move-down fa-arrow-circle-down fa-fw fas" title="' . $this->language->lang('MOVE_DOWN') . '"></i>',
			'ICON_MOVE_DOWN_DISABLED'	=> '<i class="acp-icon acp-icon-disabled fa-arrow-circle-down fa-fw fas" title="' . $this->language->lang('MOVE_DOWN') . '"></i>',
			'ICON_EDIT'					=> '<i class="acp-icon acp-icon-settings fa-gear fa-fw fas" title="' . $this->language->lang('EDIT') . '"></i>',
			'ICON_EDIT_DISABLED'		=> '<i class="acp-icon acp-icon-disabled fa-gear fa-fw fas" title="' . $this->language->lang('EDIT') . '"></i>',
			'ICON_DELETE'				=> '<i class="acp-icon acp-icon-delete fa-xmark-circle fa-fw fas" title="' . $this->language->lang('DELETE') . '"></i>',
			'ICON_DELETE_DISABLED'		=> '<i class="acp-icon acp-icon-disabled fa-xmark-circle fa-fw fas" title="' . $this->language->lang('DELETE') . '"></i>',
			'ICON_SYNC'					=> '<i class="acp-icon acp-icon-resync fa-arrows-rotate fa-fw fas" title="' . $this->language->lang('RESYNC') . '"></i>',
			'ICON_SYNC_DISABLED'		=> '<i class="acp-icon acp-icon-disabled fa-arrows-rotate fa-fw fas" title="' . $this->language->lang('RESYNC') . '"></i>',

			'S_USER_ID'				=> $this->user->data['user_id'],
			'S_USER_LANG'			=> $this->language->lang('USER_LANG'),
			'S_CONTENT_DIRECTION'	=> $this->language->lang('DIRECTION'),
			'S_CONTENT_ENCODING'	=> 'UTF-8',
			'S_CONTENT_FLOW_BEGIN'	=> ($this->language->lang('DIRECTION') == 'ltr') ? 'left' : 'right',
			'S_CONTENT_FLOW_END'	=> ($this->language->lang('DIRECTION') == 'ltr') ? 'right' : 'left',

			'CONTAINER_EXCEPTION'	=> $container_exception,
		]);

		// An array of http headers that phpBB will set. The following event may override these.
		$http_headers = $default_headers;

		/**
		 * Execute code and/or overwrite _common_ template variables after they have been assigned.
		 *
		 * @event core.adm_page_header_after
		 * @var	string	page_title		Page title
		 * @var	array	http_headers	HTTP headers that should be set by phpbb
		 *
		 * @since 3.1.0-RC3
		 * @changed 4.0.0-a3 Moved to controller helper display_adm_header() method
		 */
		$vars = ['page_title', 'http_headers'];
		extract($this->dispatcher->trigger_event('core.adm_page_header_after', compact($vars)));

		$this->adm_http_headers = $http_headers;

		if ($send_headers)
		{
			foreach ($http_headers as $hname => $hval)
			{
				header((string) $hname . ': ' . (string) $hval);
			}
		}

		return $http_headers;
	}

	/**
	 * Handle display actions for ACP footer, e.g. SQL report and credit line
	 *
	 * @param bool $copyright_html Flag whether copyright HTML should be displayed
	 *
	 * @return void
	 */
	public function display_adm_footer(bool $copyright_html = true): void
	{
		$this->display_sql_report();

		$this->template->assign_vars([
			'DEBUG_OUTPUT'		=> phpbb_generate_debug_output($this->db, $this->config, $this->auth, $this->user, $this->dispatcher),
			'TRANSLATION_INFO'	=> $this->language->is_set('TRANSLATION_INFO') ? $this->language->lang('TRANSLATION_INFO') : '',
			'S_COPYRIGHT_HTML'	=> $copyright_html,
			'CREDIT_LINE'		=> $this->language->lang('POWERED_BY', '<a href="https://www.phpbb.com/">phpBB</a>&reg; Forum Software &copy; phpBB Limited'),
			'T_JQUERY_LINK'		=> !empty($this->config['allow_cdn']) && !empty($this->config['load_jquery_url']) ? $this->config['load_jquery_url'] : "{$this->root_path}assets/javascript/jquery-3.7.1.min.js",
			'S_ALLOW_CDN'		=> !empty($this->config['allow_cdn']),
			'VERSION'			=> $this->config['version'],
		]);
	}

	/**
	 * Display SQL report
	 *
	 * @return void
	 */
	public function display_sql_report()
	{
		if ($this->sql_explain && $this->request->variable('explain', false) && $this->auth->acl_get('a_'))
		{
			$this->db->sql_report('display');
		}
	}

	/**
	 * Set cron task for footer
	 *
	 * @return void
	 */
	protected function set_cron_task()
	{
		// Call cron-type script
		$call_cron = false;
		if (!defined('IN_CRON') && !$this->config['use_system_cron'] && !$this->config['board_disable'] && !$this->user->data['is_bot'] && !$this->cache->get('_cron.lock_check'))
		{
			$call_cron = true;
			$time_now = (!empty($this->user->time_now) && is_int($this->user->time_now)) ? $this->user->time_now : time();

			// Any old lock present?
			if (!empty($this->config['cron_lock']))
			{
				$cron_time = explode(' ', $this->config['cron_lock']);

				// If 1 hour lock is present we do not set a cron task
				if ($cron_time[0] + 3600 >= $time_now)
				{
					$call_cron = false;
				}
			}
		}

		// Call cron job?
		if ($call_cron)
		{
			$task = $this->cron_manager->find_one_ready_task();

			if ($task)
			{
				$cron_task_tag = $task->get_html_tag();
				$this->template->assign_var('RUN_CRON_TASK', $cron_task_tag);
			}
			else
			{
				$this->cache->put('_cron.lock_check', true, 60);
			}
		}
	}
}
