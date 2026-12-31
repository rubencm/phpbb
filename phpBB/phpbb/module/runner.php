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

namespace phpbb\module;

use phpbb\di\service_collection;
use phpbb\language\language;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stateless service that loads, instantiates, configures, and executes module classes.
 */
class runner
{
	/** @var language */
	protected $language;

	/** @var request_interface */
	protected $request;

	/** @var template */
	protected $template;

	/** @var user */
	protected $user;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $phpbb_admin_path;

	/** @var string */
	protected $php_ext;

	/** @var service_collection|null */
	protected $controllers;

	/**
	 * Constructor
	 *
	 * @param language					$language			Language service
	 * @param request_interface			$request			Request service
	 * @param template					$template			Template service
	 * @param user						$user				User service
	 * @param string					$phpbb_root_path	phpBB root path
	 * @param string					$adm_relative_path	Relative admin directory path
	 * @param string					$php_ext			PHP file extension
	 * @param service_collection|null	$controllers		Optional collection of DI module controllers
	 */
	public function __construct(
		language $language,
		request_interface $request,
		template $template,
		user $user,
		string $phpbb_root_path,
		string $adm_relative_path,
		string $php_ext,
		service_collection|null $controllers = null
	)
	{
		$this->language = $language;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->phpbb_admin_path = defined('PHPBB_ADMIN_PATH') ? PHPBB_ADMIN_PATH : $phpbb_root_path . $adm_relative_path;
		$this->php_ext = $php_ext;
		$this->controllers = $controllers;
	}

	/**
	 * Normalise a standalone module name for a given class (e.g. 'board' -> 'acp_board').
	 *
	 * @param string	$module_class
	 * @param string	$module_name
	 *
	 * @return string
	 */
	public function resolve_module_name(string $module_class, string $module_name): string
	{
		if (!class_exists($module_name) && substr($module_name, 0, strlen($module_class) + 1) !== $module_class . '_')
		{
			return $module_class . '_' . $module_name;
		}

		return $module_name;
	}

	/**
	 * Load the module file if needed, instantiate the module class, and configure its style and u_action.
	 *
	 * @param string					$module_class	Module class (acp, mcp, ucp)
	 * @param string					$include_path	Base include directory
	 * @param string					$module_name	Module class/basename
	 * @param string					$module_mode	Active module mode
	 * @param array<string, mixed>|null	$active_row		Optional active row from the built module list
	 * @param object|null				$parent			Optional parent object passed to the module constructor
	 * @param bool|string				$module_url		Optional base URL override (non-admin)
	 *
	 * @return object
	 */
	public function instantiate(
		string $module_class,
		string $include_path,
		string $module_name,
		string $module_mode = '',
		array|null $active_row = null,
		object|null $parent = null,
		bool|string $module_url = false
	): object
	{
		$controller = $this->resolve_controller($module_class, $module_name);
		if ($controller !== null)
		{
			$this->configure_style($controller);

			if (!($controller instanceof controller_interface))
			{
				$controller->u_action = $this->build_action_url($module_class, $module_name, $module_mode, $active_row, $module_url);
			}

			return $controller;
		}

		if ($include_path === '')
		{
			$include_path = $this->phpbb_root_path . 'includes/';
		}
		else if (substr($include_path, -1) !== '/')
		{
			$include_path .= '/';
		}

		$module_path = $include_path . $module_class;

		// new modules use the full class names, old ones are always called <type>_<name>, e.g. acp_board
		if (!class_exists($module_name))
		{
			$file_path = "$module_path/$module_name.{$this->php_ext}";
			if (!file_exists($file_path))
			{
				trigger_error($this->language->lang('MODULE_NOT_FIND', $file_path), E_USER_ERROR);
			}

			$this->include_module_file($file_path);

			if (!class_exists($module_name))
			{
				trigger_error($this->language->lang('MODULE_FILE_INCORRECT_CLASS', $file_path, $module_name), E_USER_ERROR);
			}
		}

		$instance = new $module_name($parent);
		$this->configure_style($instance);

		$instance->u_action = $this->build_action_url($module_class, $module_name, $module_mode, $active_row, $module_url);

		// Assign the module path for re-usage
		if (property_exists($instance, 'module_path'))
		{
			$instance->module_path = $module_path . '/';
		}

		return $instance;
	}

	/**
	 * Build the base action URL (u_action) for a module invocation.
	 *
	 * @param string					$module_class	Module class (acp, mcp, ucp)
	 * @param string					$module_name	Module class/basename
	 * @param string					$module_mode	Active module mode
	 * @param array<string, mixed>|null	$active_row		Optional active row from the built module list
	 * @param bool|string				$module_url		Optional base URL override (non-admin)
	 *
	 * @return string
	 */
	public function build_action_url(
		string $module_class,
		string $module_name,
		string $module_mode = '',
		array|null $active_row = null,
		bool|string $module_url = false
	): string
	{
		$icat = (string) $this->request->variable('icat', '');
		$identifier = $this->get_module_identifier($module_name);

		if ($module_class === 'acp' && defined('IN_ADMIN') && $module_url === false)
		{
			if ($icat === '' && $active_row !== null && !empty($active_row['is_duplicate']))
			{
				$icat = (string) $active_row['parent'];
			}

			$u_action = append_sid("{$this->phpbb_admin_path}index.{$this->php_ext}", 'i=' . $identifier)
				. ($icat !== '' ? '&amp;icat=' . $icat : '')
				. "&amp;mode={$module_mode}";
		}
		else
		{
			if ($module_url !== false)
			{
				$base_url = (string) $module_url;
			}
			else
			{
				$page_dir = !empty($this->user->page['page_dir']) ? $this->user->page['page_dir'] . '/' : '';
				$base_url = $this->phpbb_root_path . $page_dir . $this->user->page['page_name'];
			}

			$u_action = append_sid($base_url, 'i=' . $identifier)
				. ($icat !== '' ? '&amp;icat=' . $icat : '')
				. "&amp;mode={$module_mode}";
		}

		if ($active_row !== null && !empty($active_row['url_extra']))
		{
			$u_action .= '&amp;' . (string) $active_row['url_extra'];
		}

		return $u_action;
	}

	/**
	 * Execute the entry point of an instantiated module or DI controller.
	 *
	 * @param object			$instance
	 * @param string			$module_class
	 * @param string			$module_name
	 * @param bool|string|null	$module_mode
	 * @param string			$u_action
	 *
	 * @return Response|null
	 */
	public function execute(
		object $instance,
		string $module_class,
		string $module_name,
		bool|string|null $module_mode = false,
		string $u_action = ''
	): Response|null
	{
		$prefix = $module_class . '_';
		$short_name = (strpos($module_name, '\\') === false && str_starts_with($module_name, $prefix))
			? substr($module_name, strlen($prefix))
			: $module_name;

		if ($instance instanceof controller_interface)
		{
			return $instance->handle($short_name, (string) $module_mode, $u_action);
		}

		$instance->main($short_name, $module_mode);

		return null;
	}

	/**
	 * Instantiate (or resolve from DI) and optionally execute a module in a single call.
	 *
	 * Returns a Symfony Response when executing a controller_interface service,
	 * or the module instance otherwise.
	 *
	 * @param string					$module_class
	 * @param string					$include_path
	 * @param string					$module_name
	 * @param bool|string|null			$module_mode
	 * @param array<string, mixed>|null	$active_row
	 * @param object|null				$parent
	 * @param bool|string				$module_url
	 * @param bool						$execute_module
	 *
	 * @return object
	 */
	public function run(
		string $module_class,
		string $include_path,
		string $module_name,
		bool|string|null $module_mode = '',
		array|null $active_row = null,
		object|null $parent = null,
		bool|string $module_url = false,
		bool $execute_module = true
	): object
	{
		$instance = $this->instantiate(
			$module_class,
			$include_path,
			$module_name,
			(string) $module_mode,
			$active_row,
			$parent,
			$module_url
		);

		if ($execute_module)
		{
			$u_action = ($instance instanceof controller_interface)
				? $this->build_action_url($module_class, $module_name, (string) $module_mode, $active_row, $module_url)
				: '';

			$response = $this->execute($instance, $module_class, $module_name, $module_mode, $u_action);
			if ($response !== null)
			{
				return $response;
			}
		}

		return $instance;
	}

	/**
	 * Check whether the requested module is backed by a controller_interface DI service.
	 *
	 * @param string	$module_class
	 * @param string	$module_name
	 *
	 * @return bool
	 */
	public function is_controller(string $module_class, string $module_name): bool
	{
		if ($this->controllers === null)
		{
			return false;
		}

		$service_id = $this->find_controller_service_id($module_class, $module_name);
		if ($service_id === null)
		{
			return false;
		}

		$service_classes = $this->controllers->get_service_classes();
		if (isset($service_classes[$service_id]) && is_string($service_classes[$service_id]))
		{
			return is_subclass_of($service_classes[$service_id], controller_interface::class);
		}

		$controller = $this->controllers->offsetGet($service_id);
		return $controller instanceof controller_interface;
	}

	/**
	 * Resolve a module controller service from the registered DI collection, if available.
	 *
	 * @param string	$module_class
	 * @param string	$module_name
	 *
	 * @return object|null
	 */
	protected function resolve_controller(string $module_class, string $module_name): object|null
	{
		if ($this->controllers === null)
		{
			return null;
		}

		$service_id = $this->find_controller_service_id($module_class, $module_name);
		if ($service_id === null)
		{
			return null;
		}

		$controller = $this->controllers->offsetGet($service_id);
		return is_object($controller) ? $controller : null;
	}

	/**
	 * Find the service ID for a module in the registered DI controller collection, if present.
	 *
	 * @param string	$module_class
	 * @param string	$module_name
	 *
	 * @return string|null
	 */
	protected function find_controller_service_id(string $module_class, string $module_name): string|null
	{
		if ($this->controllers === null)
		{
			return null;
		}

		$prefix = $module_class . '_';
		$short_name = (strpos($module_name, '\\') === false && str_starts_with($module_name, $prefix))
			? substr($module_name, strlen($prefix))
			: $module_name;

		$service_classes = $this->controllers->get_service_classes();
		$matches_panel = function (string $id) use ($module_class, $service_classes): bool {
			$class = $service_classes[$id] ?? null;
			if (!is_string($class) || !class_exists($class))
			{
				$instance = $this->controllers->offsetGet($id);
				if (!($instance instanceof controller_interface))
				{
					return true;
				}
				return $instance::get_module_info()->module_class === $module_class;
			}
			if (!is_subclass_of($class, controller_interface::class))
			{
				return true;
			}
			return $class::get_module_info()->module_class === $module_class;
		};

		$service_id = "module.{$module_class}.{$short_name}";
		if ($this->controllers->offsetExists($service_id) && $matches_panel($service_id))
		{
			return $service_id;
		}

		if ($this->controllers->offsetExists($module_name) && $matches_panel($module_name))
		{
			return $module_name;
		}

		$normalized_target = ltrim($module_name, '\\');
		$prefixed_short = $prefix . $short_name;

		foreach ($service_classes as $id => $service_class)
		{
			$id = (string) $id;
			if (!is_string($service_class) || !$matches_panel($id))
			{
				continue;
			}

			if (ltrim($service_class, '\\') === $normalized_target)
			{
				return $id;
			}

			if (is_subclass_of($service_class, controller_interface::class))
			{
				$info = $service_class::get_module_info();
				$normalized_filename = ltrim($info->filename, '\\');
				if ($normalized_filename !== '' && ($normalized_filename === $normalized_target || $normalized_filename === $prefixed_short))
				{
					return $id;
				}
			}
		}

		return null;
	}

	/**
	 * Configure extension-specific template paths when the module class belongs to an extension.
	 *
	 * @param object	$instance
	 *
	 * @return void
	 */
	protected function configure_style(object $instance): void
	{
		$module_dir = explode('\\', get_class($instance));
		if (!isset($module_dir[1]))
		{
			return;
		}

		if (defined('IN_ADMIN'))
		{
			$module_style_dir = $this->phpbb_root_path . 'ext/' . $module_dir[0] . '/' . $module_dir[1] . '/adm/style';
			if (is_dir($module_style_dir))
			{
				$this->template->set_custom_style(
					[
						[
							'name'		=> 'adm',
							'ext_path'	=> 'adm/style/',
						],
					],
					[
						$module_style_dir,
						$this->phpbb_admin_path . 'style',
						$this->phpbb_root_path . 'styles/all/imgs/',
						$this->phpbb_root_path . 'styles/all/template/',
					]
				);
			}
		}
		else
		{
			$module_style_dir = 'ext/' . $module_dir[0] . '/' . $module_dir[1] . '/styles';
			if (is_dir($this->phpbb_root_path . $module_style_dir))
			{
				$this->template->set_style([$module_style_dir, 'styles']);
			}
		}
	}

	/**
	 * Format a module basename for URL query parameters (encoding backslashes as dashes).
	 *
	 * @param string	$basename
	 *
	 * @return string
	 */
	protected function get_module_identifier(string $basename): string
	{
		if (strpos($basename, '\\') === false)
		{
			return $basename;
		}

		return str_replace('\\', '-', $basename);
	}

	/**
	 * Include a legacy module PHP file with standard phpBB path variables in scope.
	 *
	 * @param string	$file_path
	 *
	 * @return void
	 */
	protected function include_module_file(string $file_path): void
	{
		$phpbb_root_path = $this->phpbb_root_path;
		$phpbb_admin_path = $this->phpbb_admin_path;
		$phpEx = $this->php_ext;

		include($file_path);
	}
}
