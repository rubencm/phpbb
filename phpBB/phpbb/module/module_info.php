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

/**
 * Immutable metadata definition for a module controller and its modes.
 */
class module_info
{
	/** @var string */
	public readonly string $module_class;

	/** @var string */
	public readonly string $title;

	/** @var array<string, module_mode> */
	public readonly array $modes;

	/** @var string */
	public readonly string $filename;

	/**
	 * Constructor
	 *
	 * @param string						$module_class	Module class (acp, mcp, ucp)
	 * @param string						$title			Language key for the module title
	 * @param array<string, module_mode>	$modes			Map of mode_name => module_mode
	 * @param string						$filename		Optional legacy module basename (e.g. 'acp_php_info')
	 */
	public function __construct(
		string $module_class,
		string $title,
		array $modes,
		string $filename = ''
	)
	{
		if ($module_class === '' || $title === '' || empty($modes))
		{
			throw new \InvalidArgumentException('Module class, title, and modes must not be empty.');
		}

		foreach ($modes as $mode_name => $mode)
		{
			if (!is_string($mode_name) || $mode_name === '' || !($mode instanceof module_mode))
			{
				throw new \InvalidArgumentException('Each entry in $modes must map a non-empty mode name string to a module_mode instance.');
			}
		}

		$this->module_class = $module_class;
		$this->title = $title;
		$this->modes = $modes;
		$this->filename = $filename;
	}

	/**
	 * Export module metadata in the legacy module_manager array shape.
	 *
	 * @param string	$default_filename	Fallback filename when $this->filename is empty
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(string $default_filename = ''): array
	{
		$modes = [];
		foreach ($this->modes as $mode_name => $mode)
		{
			$modes[$mode_name] = $mode->to_array();
		}

		$resolved_filename = $this->filename !== '' ? $this->filename : $default_filename;

		$data = [
			'title'	=> $this->title,
			'modes'	=> $modes,
		];

		if ($resolved_filename !== '')
		{
			$data = ['filename' => $resolved_filename] + $data;
		}

		return $data;
	}
}
