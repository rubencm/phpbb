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

namespace phpbb\db\migration\data\v400;

use phpbb\db\doctrine\table_helper;
use phpbb\db\migration\migration;

class storage_track_index extends migration
{
	public function effectively_installed()
	{
		$storage_table = $this->tables['storage'] ?? $this->table_prefix . 'storage';

		return $this->db_tools->sql_unique_index_exists($storage_table, table_helper::generate_shortname('storage') . '_uidx_storage')
			|| $this->db_tools->sql_unique_index_exists($storage_table, 'uidx_storage');
	}

	public static function depends_on()
	{
		return [
			'\phpbb\db\migration\data\v400\storage_track',
			'\phpbb\db\migration\data\v400\storage_track_deduplicate',
		];
	}

	public function update_schema()
	{
		return [
			'add_unique_index'	=> [
				$this->table_prefix . 'storage'		=> [
					'uidx_storage'	=> ['file_path', 'storage'],
				],
			]
		];
	}

	public function revert_schema()
	{
		return [
			'drop_keys' => [
				$this->table_prefix . 'storage' => [
					'uidx_storage',
				],
			],
		];
	}
}
