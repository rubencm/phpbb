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

use Symfony\Component\HttpFoundation\Response;

/**
 * Interface for stateless module controllers registered as DI services.
 */
interface controller_interface
{
	/**
	 * Return static module metadata (class, filename, title, and modes) for discovery.
	 *
	 * @return module_info
	 */
	public static function get_module_info(): module_info;

	/**
	 * Execute the module controller for the requested mode.
	 *
	 * @param string	$id			Short module identifier (e.g. 'php_info')
	 * @param string	$mode		Active module mode (e.g. 'info')
	 * @param string	$u_action	Base action URL for forms and links
	 *
	 * @return Response
	 */
	public function handle(string $id, string $mode, string $u_action): Response;
}
