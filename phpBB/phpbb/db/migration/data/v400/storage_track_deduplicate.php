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

use phpbb\cache\driver\driver_interface as cache_driver_interface;
use phpbb\db\doctrine\table_helper;
use phpbb\db\migration\container_aware_migration;

class storage_track_deduplicate extends container_aware_migration
{
	private const BATCH_SIZE = 100;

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
		];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'deduplicate_storage']]],
		];
	}

	public function deduplicate_storage()
	{
		$storage_table = $this->tables['storage'] ?? $this->table_prefix . 'storage';

		$sql = 'SELECT storage, file_path, MIN(file_id) AS keep_id
			FROM ' . $storage_table . '
			GROUP BY storage, file_path
			HAVING COUNT(file_id) > 1';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$duplicates = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($duplicates))
		{
			return;
		}

		$affected_storages = [];
		foreach ($duplicates as $row)
		{
			$affected_storages[(string) $row['storage']] = true;

			$sql = 'DELETE FROM ' . $storage_table . "
				WHERE storage = '" . $this->db->sql_escape((string) $row['storage']) . "'
					AND file_path = '" . $this->db->sql_escape((string) $row['file_path']) . "'
					AND file_id <> " . (int) $row['keep_id'];
			$this->db->sql_query($sql);
		}

		if ($this->container !== null && $this->container->has('cache.driver'))
		{
			/** @var cache_driver_interface $cache */
			$cache = $this->container->get('cache.driver');
			foreach (array_keys($affected_storages) as $storage_name)
			{
				$cache->destroy('_storage_' . $storage_name . '_totalsize');
				$cache->destroy('_storage_' . $storage_name . '_numfiles');
			}
		}

		if (count($duplicates) === self::BATCH_SIZE)
		{
			return 1;
		}
	}
}
