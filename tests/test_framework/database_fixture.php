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

namespace phpbb\tests\test_framework;

/**
* Declarative attribute for attaching XML or PHP fixture files to a database
* test class or individual test method.
*/
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class database_fixture
{
	/** @var list<string> */
	public readonly array $paths;

	public function __construct(string ...$paths)
	{
		$this->paths = array_values($paths);
	}
}
