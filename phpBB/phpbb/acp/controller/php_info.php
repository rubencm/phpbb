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

namespace phpbb\acp\controller;

use phpbb\controller\helper;
use phpbb\exception\http_exception;
use phpbb\language\language;
use phpbb\module\controller_interface;
use phpbb\module\module_info;
use phpbb\module\module_mode;
use phpbb\template\template;
use Symfony\Component\HttpFoundation\Response;

/**
 * ACP PHP information module controller.
 */
class php_info implements controller_interface
{
	protected helper $controller_helper;
	protected language $language;
	protected template $template;

	/**
	 * Constructor
	 *
	 * @param helper	$controller_helper	Controller helper
	 * @param language	$language			Language service
	 * @param template	$template			Template service
	 */
	public function __construct(helper $controller_helper, language $language, template $template)
	{
		$this->controller_helper = $controller_helper;
		$this->language = $language;
		$this->template = $template;
	}

	/**
	 * {@inheritdoc}
	 */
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

	/**
	 * {@inheritdoc}
	 */
	public function handle(string $id, string $mode, string $u_action): Response
	{
		if ($mode !== 'info')
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'NO_MODE');
		}

		$output = $this->format_phpinfo($this->get_phpinfo());

		if ($output === '')
		{
			throw new http_exception(Response::HTTP_OK, 'NO_PHPINFO_AVAILABLE');
		}

		$this->template->assign_var('PHPINFO', $output);

		return $this->controller_helper->render('acp_php_info.html', $this->language->lang('ACP_PHP_INFO'));
	}

	/**
	 * Capture raw HTML output from phpinfo().
	 *
	 * @return string
	 */
	protected function get_phpinfo(): string
	{
		if (!function_exists('phpinfo'))
		{
			return '';
		}

		ob_start();
		try
		{
			phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES | INFO_VARIABLES);
		}
		finally
		{
			$phpinfo = ob_get_clean();
		}

		return ($phpinfo === false) ? '' : trim($phpinfo);
	}

	/**
	 * Stylise raw phpinfo() HTML output to match phpBB's ACP markup.
	 *
	 * @param string	$phpinfo
	 *
	 * @return string
	 */
	protected function format_phpinfo(string $phpinfo): string
	{
		if ($phpinfo === '')
		{
			return '';
		}

		// Here we play around a little with the PHP Info HTML to try and stylise
		// it along phpBB's lines ... hopefully without breaking anything. The idea
		// for this was nabbed from the PHP annotated manual
		$body_start = stripos($phpinfo, '<body');
		$body_open_end = ($body_start !== false) ? strpos($phpinfo, '>', $body_start) : false;
		$body_close = ($body_open_end !== false) ? strripos($phpinfo, '</body>', $body_open_end) : false;

		if ($body_open_end === false || $body_close === false || $body_close <= $body_open_end)
		{
			return '';
		}

		$output = substr($phpinfo, $body_open_end + 1, $body_close - $body_open_end - 1);

		$output = preg_replace('#<table[^>]+>#i', '<table>', $output);
		if ($output === null)
		{
			return '';
		}

		$output = preg_replace_callback(
			'#<tr class="v"><td>([^<]*(?:<(?!/td>)[^<]*)*)</td></tr>#i',
			[$this, 'format_header_row'],
			$output
		);
		if ($output === null)
		{
			return '';
		}

		$output = preg_replace('#<img border="0"#i', '<img', $output);
		if ($output === null)
		{
			return '';
		}

		$output = str_replace(
			['class="e"', 'class="v"', 'class="h"', '<hr />', '<font', '</font>'],
			['class="row1"', 'class="row2"', '', '', '<span', '</span>'],
			$output
		);

		// Fix invalid anchor names (eg "module_Zend Optimizer")
		$output = preg_replace_callback('#<a name="([^"]+)">#', [$this, 'remove_spaces'], $output);
		if ($output === null || $output === '')
		{
			return '';
		}

		$center_prefix = '<div class="center">';
		$center_start = stripos($output, $center_prefix);
		$center_end = ($center_start !== false) ? strripos($output, '</div>', $center_start) : false;
		if ($center_start !== false && $center_end !== false && $center_end >= $center_start + strlen($center_prefix))
		{
			$output = substr(
				$output,
				$center_start + strlen($center_prefix),
				$center_end - $center_start - strlen($center_prefix)
			);
		}

		return (trim($output) === '') ? '' : $output;
	}

	/**
	 * Wrap single-column phpinfo header/credits cells in a styled two-column or one-column table.
	 *
	 * @param array<int, string>	$matches
	 *
	 * @return string
	 */
	protected function format_header_row(array $matches): string
	{
		$cell = $matches[1];
		if (preg_match('#\A(.*?<a[^>]*><img[^>]*></a>)(.*)\z#is', $cell, $parts))
		{
			return '<tr class="row1"><td><table class="type2"><tr><td>' . $parts[2] . '</td><td>' . $parts[1] . '</td></tr></table></td></tr>';
		}

		return '<tr class="row1"><td><table class="type2"><tr><td>' . $cell . '</td></tr></table></td></tr>';
	}

	/**
	 * Replace spaces in phpinfo anchor names with underscores.
	 *
	 * @param array<int, string>	$matches
	 *
	 * @return string
	 */
	protected function remove_spaces(array $matches): string
	{
		return '<a name="' . str_replace(' ', '_', $matches[1]) . '">';
	}
}
