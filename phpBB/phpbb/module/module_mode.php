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
 * Immutable metadata definition for a single module mode.
 */
class module_mode
{
	/** @var string */
	public readonly string $title;

	/** @var array<int, string> */
	public readonly array $cat;

	/** @var string */
	public readonly string $auth;

	/** @var bool */
	public readonly bool $display;

	/** @var array<int, string>|false|string */
	public readonly array|false|string $before;

	/** @var array<int, string>|false|string */
	public readonly array|false|string $after;

	/**
	 * Constructor
	 *
	 * @param string							$title		Language key for the mode title
	 * @param array<int, string>				$cat		Parent category language keys
	 * @param string							$auth		Module authorisation expression
	 * @param bool								$display	Whether the mode is visible in navigation
	 * @param array<int, string>|false|string	$before		Optional migration ordering hint (before)
	 * @param array<int, string>|false|string	$after		Optional migration ordering hint (after)
	 */
	public function __construct(
		string $title,
		array $cat = [],
		string $auth = '',
		bool $display = true,
		array|false|string $before = false,
		array|false|string $after = false
	)
	{
		if ($title === '')
		{
			throw new \InvalidArgumentException('Mode title must not be empty.');
		}

		foreach (['before' => $before, 'after' => $after] as $param => $hint)
		{
			if (is_array($hint) && (count($hint) !== 2 || !isset($hint[0], $hint[1]) || !is_string($hint[0]) || !is_string($hint[1])))
			{
				throw new \InvalidArgumentException(sprintf('$%s array hint must be a 2-element [mode, langname] string list.', $param));
			}
		}

		$this->title = $title;
		$this->cat = array_values($cat);
		$this->auth = $auth;
		$this->display = $display;
		$this->before = $before;
		$this->after = $after;
	}

	/**
	 * Export mode metadata in the legacy module_manager array shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array
	{
		$data = [
			'title'	=> $this->title,
			'auth'	=> $this->auth,
			'cat'	=> $this->cat,
		];

		if (!$this->display)
		{
			$data['display'] = false;
		}

		if ($this->before !== false)
		{
			$data['before'] = $this->before;
		}

		if ($this->after !== false)
		{
			$data['after'] = $this->after;
		}

		return $data;
	}
}
