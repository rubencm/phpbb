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

use phpbb\db\migration\migration;

class storage_backup_data extends migration
{
	private const BATCH_SIZE = 100;

	public static function depends_on()
	{
		return [
			'\phpbb\db\migration\data\v400\storage_backup',
		];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'update_backup_data']]],
		];
	}

	public function revert_data()
	{
		return [
			['custom', [[$this, 'revert_backup_data']]],
		];
	}

	public function update_backup_data()
	{
		$methods = ['sql', 'sql.gz', 'sql.bz2'];
		$backups_table = $this->table_prefix . 'backups';

		$existing_files = [];
		$sql = 'SELECT filename
			FROM ' . $backups_table;
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$existing_files[$row['filename']] = true;
		}
		$this->db->sql_freeresult($result);

		$backup_path = trim((string) $this->config['storage\\backup\\config\\path'], '/\\') ?: 'store';
		$dir = $this->phpbb_root_path . $backup_path . '/';
		$handle = @opendir($dir);

		$insert_rows = [];
		if ($handle)
		{
			while (($file = readdir($handle)) !== false)
			{
				if (isset($existing_files[$file]) || !is_file($dir . $file))
				{
					continue;
				}

				if (preg_match('#^backup_(\d{10,})_(?:[a-z\d]{16}|[a-z\d]{32})\.(sql(?:\.(?:gz|bz2))?)$#i', $file, $matches))
				{
					if (in_array(strtolower($matches[2]), $methods, true))
					{
						$existing_files[$file] = true;
						$insert_rows[] = [
							'filename'	=> $file,
						];
					}
				}
			}

			closedir($handle);
		}

		foreach (array_chunk($insert_rows, self::BATCH_SIZE) as $batch)
		{
			$this->db->sql_multi_insert($backups_table, $batch);
		}
	}

	public function revert_backup_data()
	{
		$sql = 'DELETE FROM ' . $this->table_prefix . 'backups';
		$this->db->sql_query($sql);
	}
}
