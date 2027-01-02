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

use phpbb\db\migration\container_aware_migration;
use phpbb\storage\file_tracker;

class storage_track extends container_aware_migration
{
	private const BATCH_SIZE = 100;

	public function effectively_installed()
	{
		return $this->db_tools->sql_table_exists($this->tables['storage'] ?? $this->table_prefix . 'storage');
	}

	public static function depends_on()
	{
		return [
			'\phpbb\db\migration\data\v400\storage_attachment',
			'\phpbb\db\migration\data\v400\storage_avatar',
			'\phpbb\db\migration\data\v400\storage_backup',
			'\phpbb\db\migration\data\v400\storage_backup_data',
		];
	}

	public function update_schema()
	{
		return [
			'add_tables' => [
				$this->table_prefix . 'storage'	=> [
					'COLUMNS' => [
						'file_id'			=> ['UINT', null, 'auto_increment'],
						'file_path'			=> ['VCHAR', ''],
						'storage'			=> ['VCHAR', ''],
						'filesize'			=> ['UINT:20', 0],
					],
					'PRIMARY_KEY'	=> 'file_id',
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_tables'	=> [
				$this->table_prefix . 'storage',
			],
		];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'track_avatars']]],
			['custom', [[$this, 'track_group_avatars']]],
			['custom', [[$this, 'track_attachments']]],
			['custom', [[$this, 'track_backups']]],
		];
	}

	public function track_avatars($start = 0)
	{
		$start = is_int($start) ? $start : 0;

		$sql = 'SELECT user_id, user_avatar
			FROM ' . $this->table_prefix . "users
			WHERE user_avatar_type = 'avatar.driver.upload'
				AND user_id > " . $start . '
			ORDER BY user_id ASC';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($rows))
		{
			return;
		}

		$base_dir = $this->get_storage_base_dir('avatar');
		$files = [];
		$last_id = $start;

		foreach ($rows as $row)
		{
			$last_id = (int) $row['user_id'];
			$filename = $this->resolve_avatar_filename((string) $row['user_avatar'], false);

			if ($filename === null || isset($files[$filename]))
			{
				continue;
			}

			$this->collect_existing_file($files, $base_dir, $filename);
		}

		$this->flush_tracked_batch('avatar', $files);

		if (count($rows) === self::BATCH_SIZE)
		{
			return $last_id;
		}
	}

	public function track_group_avatars($start = 0)
	{
		$start = is_int($start) ? $start : 0;

		$sql = 'SELECT group_id, group_avatar
			FROM ' . $this->table_prefix . "groups
			WHERE group_avatar_type = 'avatar.driver.upload'
				AND group_id > " . $start . '
			ORDER BY group_id ASC';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($rows))
		{
			return;
		}

		$base_dir = $this->get_storage_base_dir('avatar');
		$files = [];
		$last_id = $start;

		foreach ($rows as $row)
		{
			$last_id = (int) $row['group_id'];
			$filename = $this->resolve_avatar_filename((string) $row['group_avatar'], true);

			if ($filename === null || isset($files[$filename]))
			{
				continue;
			}

			$this->collect_existing_file($files, $base_dir, $filename);
		}

		$this->flush_tracked_batch('avatar', $files);

		if (count($rows) === self::BATCH_SIZE)
		{
			return $last_id;
		}
	}

	public function track_attachments($start = 0)
	{
		$start = is_int($start) ? $start : 0;

		$sql = 'SELECT attach_id, physical_filename, thumbnail
			FROM ' . $this->table_prefix . 'attachments
			WHERE attach_id > ' . $start . '
			ORDER BY attach_id ASC';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($rows))
		{
			return;
		}

		$base_dir = $this->get_storage_base_dir('attachment');
		$files = [];
		$last_id = $start;

		foreach ($rows as $row)
		{
			$last_id = (int) $row['attach_id'];
			$physical_filename = (string) $row['physical_filename'];

			if ($physical_filename === '')
			{
				continue;
			}

			if (!isset($files[$physical_filename]))
			{
				$this->collect_existing_file($files, $base_dir, $physical_filename);
			}

			if ((int) $row['thumbnail'] === 1)
			{
				$thumb_filename = 'thumb_' . $physical_filename;
				if (!isset($files[$thumb_filename]))
				{
					$this->collect_existing_file($files, $base_dir, $thumb_filename);
				}
			}
		}

		$this->flush_tracked_batch('attachment', $files);

		if (count($rows) === self::BATCH_SIZE)
		{
			return $last_id;
		}
	}

	public function track_backups($start = 0)
	{
		$start = is_int($start) ? $start : 0;

		$sql = 'SELECT backup_id, filename
			FROM ' . $this->table_prefix . 'backups
			WHERE backup_id > ' . $start . '
			ORDER BY backup_id ASC';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($rows))
		{
			return;
		}

		$base_dir = $this->get_storage_base_dir('backup');
		$files = [];
		$last_id = $start;

		foreach ($rows as $row)
		{
			$last_id = (int) $row['backup_id'];
			$filename = (string) $row['filename'];

			if ($filename === '' || isset($files[$filename]))
			{
				continue;
			}

			$this->collect_existing_file($files, $base_dir, $filename);
		}

		$this->flush_tracked_batch('backup', $files);

		if (count($rows) === self::BATCH_SIZE)
		{
			return $last_id;
		}
	}

	protected function get_storage_base_dir(string $storage_name): string
	{
		$path = trim((string) $this->config['storage\\' . $storage_name . '\\config\\path'], '/\\');

		return $this->phpbb_root_path . ($path !== '' ? $path . '/' : '');
	}

	protected function resolve_avatar_filename(string $avatar, bool $force_group): string|null
	{
		if ($avatar === '')
		{
			return null;
		}

		$avatar_group = $force_group;
		if ($avatar[0] === 'g')
		{
			$avatar_group = true;
			$avatar = substr($avatar, 1);
		}

		$dot_pos = strrchr($avatar, '.');
		if ($dot_pos === false || $dot_pos === '.')
		{
			return null;
		}

		$ext = strtolower(substr($dot_pos, 1));
		$id = (int) $avatar;
		if ($id <= 0)
		{
			return null;
		}

		return $this->config['avatar_salt'] . '_' . ($avatar_group ? 'g' : '') . $id . '.' . $ext;
	}

	protected function collect_existing_file(array &$files, string $base_dir, string $file_path): void
	{
		$full_path = $base_dir . $file_path;
		if (!is_file($full_path))
		{
			return;
		}

		$filesize = @filesize($full_path);
		if ($filesize === false)
		{
			return;
		}

		$files[$file_path] = [
			'file_path'	=> $file_path,
			'filesize'	=> $filesize,
		];
	}

	protected function flush_tracked_batch(string $storage_name, array $files_by_path): void
	{
		if (empty($files_by_path))
		{
			return;
		}

		/** @var file_tracker $file_tracker */
		$file_tracker = $this->container->get('storage.file_tracker');
		$storage_table = $this->tables['storage'] ?? $this->table_prefix . 'storage';

		foreach (array_chunk($files_by_path, self::BATCH_SIZE, true) as $chunk)
		{
			$sql = 'SELECT file_path
				FROM ' . $storage_table . "
				WHERE storage = '" . $this->db->sql_escape($storage_name) . "'
					AND " . $this->db->sql_in_set('file_path', array_keys($chunk));
			$result = $this->db->sql_query($sql);
			while ($row = $this->db->sql_fetchrow($result))
			{
				unset($chunk[$row['file_path']]);
			}
			$this->db->sql_freeresult($result);

			if (!empty($chunk))
			{
				$file_tracker->track_files($storage_name, array_values($chunk));
			}
		}
	}
}
