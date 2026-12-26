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

use phpbb\tests\test_framework\database_fixture;

class phpbb_test_framework_database_test_features_test extends phpbb_database_test_case
{
	public function test_inline_seed_and_database_assertions_without_get_data_set(): void
	{
		$this->seed('phpbb_config', ['config_name' => 'board_name', 'config_value' => 'phpBB']);
		$this->seed('phpbb_config', [
			['config_name' => 'enable_mod_rewrite', 'config_value' => '1'],
			['config_name' => 'sitename_short', 'config_value' => 'forum'],
		]);

		$this->assertDatabaseRowCount('phpbb_config', 3);
		$this->assertDatabaseHas('phpbb_config', ['config_name' => 'board_name', 'config_value' => 'phpBB']);
		$this->assertDatabaseMissing('phpbb_config', ['config_name' => 'nonexistent_key']);
	}

	public function test_seeded_rows_are_cleaned_between_tests(): void
	{
		$this->assertDatabaseMissing('phpbb_config', ['config_name' => 'board_name']);
		$this->assertDatabaseRowCount('phpbb_config', 0);
	}

	#[database_fixture('../config/fixtures/config.xml')]
	public function test_method_level_database_fixture_attribute_and_append_seed(): void
	{
		$this->assertDatabaseHas('phpbb_config', ['config_name' => 'foo', 'config_value' => '23']);
		$this->assertDatabaseHas('phpbb_config', ['config_name' => 'bar', 'config_value' => '42']);
		$this->assertDatabaseRowCount('phpbb_config', 2);

		$this->seed('phpbb_config', ['config_name' => 'extra', 'config_value' => '99']);
		$this->assertDatabaseRowCount('phpbb_config', 3);
	}
}
