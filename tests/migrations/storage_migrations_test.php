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

use phpbb\storage\file_tracker;
use Symfony\Component\Filesystem\Filesystem;

class phpbb_migrations_storage_migrations_test extends phpbb_database_test_case
{
	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\cache\driver\driver_interface */
	protected $cache;

	/** @var \phpbb\cache\service */
	protected $cache_service;

	/** @var \phpbb\config\db */
	protected $config;

	/** @var phpbb_mock_container_builder */
	protected $container;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\db\tools\tools_interface */
	protected $db_tools;

	/** @var \Doctrine\DBAL\Connection */
	protected $doctrine_db;

	/** @var Filesystem */
	protected $filesystem;

	/** @var \phpbb\db\migrator */
	protected $migrator;

	/** @var string */
	protected $test_root_path;

	/** @var array */
	protected $tools;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/migration_storage.xml');
	}

	protected function setUp(): void
	{
		global $cache, $db, $phpbb_dispatcher, $phpbb_log, $phpbb_root_path, $phpEx, $skip_add_log, $table_prefix, $user;

		parent::setUp();

		$skip_add_log = true;
		$this->filesystem = new Filesystem();
		$this->test_root_path = sys_get_temp_dir() . '/phpbb_storage_mig_' . uniqid('', true) . '/';
		$this->filesystem->mkdir([
			$this->test_root_path . 'files',
			$this->test_root_path . 'images/avatars/upload',
			$this->test_root_path . 'store',
		]);

		$db = $this->db = $this->new_dbal();
		$this->doctrine_db = $this->new_doctrine_dbal();
		$factory = new \phpbb\db\tools\factory();
		$this->db_tools = $factory->get($this->doctrine_db);
		$this->db_tools->set_table_prefix($table_prefix);

		// Drop storage and backups tables if pre-created by test schema so migrations build them cleanly
		if ($this->db_tools->sql_table_exists('phpbb_storage'))
		{
			$this->db_tools->sql_table_drop('phpbb_storage');
		}
		if ($this->db_tools->sql_table_exists('phpbb_backups'))
		{
			$this->db_tools->sql_table_drop('phpbb_backups');
		}

		$this->cache = new phpbb_mock_cache();
		$this->auth = new \phpbb\auth\auth();
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$this->config = new \phpbb\config\db($this->db, $this->cache, 'phpbb_config');
		$this->config->initialise($this->cache);
		$cache = $this->cache_service = new \phpbb\cache\service($this->cache, $this->config, $this->db, $phpbb_dispatcher, $phpbb_root_path, $phpEx);

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');

		$phpbb_log = new \phpbb\log\log($this->db, $user, $this->auth, $phpbb_dispatcher, $phpbb_root_path, 'adm/', $phpEx, LOG_TABLE);

		$this->container = new phpbb_mock_container_builder();
		$this->container->set('event_dispatcher', $phpbb_dispatcher);
		$this->container->set('cache.driver', $this->cache);
		$this->container->set('storage.file_tracker', new file_tracker($this->cache, $this->db, 'phpbb_storage'));

		$finder_factory = $this->createMock('\phpbb\finder\factory');
		$extension_manager = new \phpbb\extension\manager(
			$this->container,
			$this->db,
			$this->config,
			$finder_factory,
			'phpbb_ext',
			$phpbb_root_path,
			null
		);

		$module_manager = new \phpbb\module\module_manager($this->cache, $this->db, $extension_manager, 'phpbb_modules', $phpbb_root_path, $phpEx);

		$this->tools = [
			'config'		=> new \phpbb\db\migration\tool\config($this->config),
			'config_text'	=> new \phpbb\db\migration\tool\config_text(new \phpbb\config\db_text($this->db, 'phpbb_config_text')),
			'module'		=> new \phpbb\db\migration\tool\module($this->db, $user, $module_manager, 'phpbb_modules'),
			'permission'	=> new \phpbb\db\migration\tool\permission($this->db, $this->cache_service, $this->auth, $phpbb_root_path, $phpEx),
		];

		$this->migrator = new \phpbb\db\migrator(
			$this->container,
			$this->config,
			$this->db,
			$this->db_tools,
			'phpbb_migrations',
			$this->test_root_path,
			'php',
			'phpbb_',
			self::get_core_tables(),
			$this->tools,
			new \phpbb\db\migration\helper()
		);
		$this->container->set('migrator', $this->migrator);
		$this->migrator->populate_migrations(['\phpbb\db\migration\data\v400\dev']);
	}

	protected function tearDown(): void
	{
		global $skip_add_log;

		$skip_add_log = false;

		if ($this->test_root_path && $this->filesystem->exists($this->test_root_path))
		{
			$this->filesystem->remove($this->test_root_path);
		}

		if ($this->db_tools !== null && $this->migrator !== null)
		{
			if (!$this->db_tools->sql_table_exists('phpbb_backups'))
			{
				$backup_migration = $this->migrator->get_migration('\phpbb\db\migration\data\v400\storage_backup');
				$this->db_tools->perform_schema_changes($backup_migration->update_schema());
			}

			if (!$this->db_tools->sql_table_exists('phpbb_storage'))
			{
				$track_migration = $this->migrator->get_migration('\phpbb\db\migration\data\v400\storage_track');
				$this->db_tools->perform_schema_changes($track_migration->update_schema());
			}

			$index_migration = $this->migrator->get_migration('\phpbb\db\migration\data\v400\storage_track_index');
			if (!$index_migration->effectively_installed())
			{
				$this->db->sql_query('DELETE FROM phpbb_storage');
				$this->db_tools->perform_schema_changes($index_migration->update_schema());
			}
		}

		parent::tearDown();
	}

	protected function run_migrations(array $migrations): int
	{
		$this->migrator->set_migrations($migrations);
		$steps = 0;
		while (!$this->migrator->finished())
		{
			$this->migrator->update();
			$steps++;
		}

		return $steps;
	}

	protected function revert_migration(string $migration): int
	{
		$steps = 0;
		while ($this->migrator->migration_state($migration) !== false)
		{
			$this->migrator->revert($migration);
			$steps++;
		}

		return $steps;
	}

	public function test_dependencies_and_acp_storage_module(): void
	{
		$this->assertContains(
			'\phpbb\db\migration\data\v400\add_storage_permission',
			\phpbb\db\migration\data\v400\acp_storage_module::depends_on()
		);
		$this->assertContains(
			'\phpbb\db\migration\data\v400\storage_track_index',
			\phpbb\db\migration\data\v400\v400a1::depends_on()
		);

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\add_storage_permission',
			'\phpbb\db\migration\data\v400\acp_storage_module',
		]);

		$this->assertTrue($this->tools['permission']->exists('a_storage'));
		$this->assertTrue($this->tools['module']->exists('acp', 'ACP_SERVER_CONFIGURATION', 'ACP_STORAGE_SETTINGS'));

		// Reverting add_storage_permission must first revert acp_storage_module due to depends_on()
		$this->revert_migration('\phpbb\db\migration\data\v400\add_storage_permission');
		$this->assertFalse($this->tools['module']->exists('acp', 'ACP_SERVER_CONFIGURATION', 'ACP_STORAGE_SETTINGS'));
		$this->assertFalse($this->tools['permission']->exists('a_storage'));
	}

	public function test_attachment_and_avatar_path_apply_and_revert(): void
	{
		$this->config->set('upload_path', 'custom_uploads');
		$this->config->set('avatar_path', 'custom_avatars');
		$this->filesystem->mkdir([
			$this->test_root_path . 'custom_uploads',
			$this->test_root_path . 'custom_avatars',
		]);

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_attachment',
			'\phpbb\db\migration\data\v400\storage_avatar',
		]);

		$this->assertSame('custom_uploads', $this->config['storage\\attachment\\config\\path']);
		$this->assertSame('custom_avatars', $this->config['storage\\avatar\\config\\path']);
		$this->assertFalse(isset($this->config['upload_path']));
		$this->assertFalse(isset($this->config['avatar_path']));

		$this->revert_migration('\phpbb\db\migration\data\v400\storage_attachment');
		$this->revert_migration('\phpbb\db\migration\data\v400\storage_avatar');

		$this->assertSame('files', $this->config['upload_path']);
		$this->assertSame('images/avatars/upload', $this->config['avatar_path']);
		$this->assertFalse(isset($this->config['storage\\attachment\\provider']));
		$this->assertFalse(isset($this->config['storage\\avatar\\provider']));

		// Also verify fallback when legacy upload_path / avatar_path are empty strings
		$this->config->set('upload_path', '');
		$this->config->set('avatar_path', '');

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_attachment',
			'\phpbb\db\migration\data\v400\storage_avatar',
		]);

		$this->assertSame('files', $this->config['storage\\attachment\\config\\path']);
		$this->assertSame('images/avatars/upload', $this->config['storage\\avatar\\config\\path']);
	}

	public function test_storage_backup_and_backup_data(): void
	{
		file_put_contents($this->test_root_path . 'store/backup_1700000001_0123456789abcdef.sql', '-- sql');
		file_put_contents($this->test_root_path . 'store/backup_1700000002_0123456789abcdef.SQL.GZ', 'gz');
		$this->filesystem->mkdir($this->test_root_path . 'store/backup_1700000003_0123456789abcdef.sql');
		file_put_contents($this->test_root_path . 'store/unrelated.sql', '-- ignore');

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_backup',
			'\phpbb\db\migration\data\v400\storage_backup_data',
		]);

		$this->assertSame(['backup_1700000001_0123456789abcdef.sql', 'backup_1700000002_0123456789abcdef.SQL.GZ'], $this->fetch_backup_filenames());

		// Revert and re-apply storage_backup_data: must clear rows and re-insert without duplicates
		$this->revert_migration('\phpbb\db\migration\data\v400\storage_backup_data');
		$this->assertSame([], $this->fetch_backup_filenames());

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_backup',
			'\phpbb\db\migration\data\v400\storage_backup_data',
		]);
		$this->assertSame(['backup_1700000001_0123456789abcdef.sql', 'backup_1700000002_0123456789abcdef.SQL.GZ'], $this->fetch_backup_filenames());

		// Revert storage_backup_data first, then verify storage_backup takes exactly 3 revert steps (2 config + 1 schema)
		$this->revert_migration('\phpbb\db\migration\data\v400\storage_backup_data');
		$backup_revert_steps = $this->revert_migration('\phpbb\db\migration\data\v400\storage_backup');
		$this->assertSame(3, $backup_revert_steps);
		$this->assertFalse($this->db_tools->sql_table_exists('phpbb_backups'));
	}

	public function test_storage_track_pagination_group_avatars_and_deduplication(): void
	{
		// Create physical avatar files (personal user 2, shared group 4, group-only group 5)
		file_put_contents($this->test_root_path . 'images/avatars/upload/testsalt_2.png', 'user2-avatar');
		file_put_contents($this->test_root_path . 'images/avatars/upload/testsalt_g4.jpg', 'group4-avatar');
		file_put_contents($this->test_root_path . 'images/avatars/upload/testsalt_g5.png', 'group5-only-avatar');

		// Create physical attachment + thumbnail + 105 extra attachments to exercise >100 batch pagination
		file_put_contents($this->test_root_path . 'files/attach_with_thumb', 'main-attachment-content');
		file_put_contents($this->test_root_path . 'files/thumb_attach_with_thumb', 'thumb-content');

		$extra_attachments = [];
		for ($i = 10; $i < 115; $i++)
		{
			$phys = 'paginated_attach_' . $i;
			file_put_contents($this->test_root_path . 'files/' . $phys, 'data-' . $i);
			$extra_attachments[] = [
				'attach_id'			=> $i,
				'physical_filename'	=> $phys,
				'real_filename'		=> $phys . '.bin',
				'thumbnail'			=> 0,
				'extension'			=> 'bin',
				'mimetype'			=> 'application/octet-stream',
				'attach_comment'	=> '',
			];
		}
		$this->db->sql_multi_insert('phpbb_attachments', $extra_attachments);

		// Create one physical backup file
		file_put_contents($this->test_root_path . 'store/backup_1700000099_0123456789abcdef.sql', '-- backup-sql');

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_attachment',
			'\phpbb\db\migration\data\v400\storage_avatar',
			'\phpbb\db\migration\data\v400\storage_backup',
			'\phpbb\db\migration\data\v400\storage_backup_data',
			'\phpbb\db\migration\data\v400\storage_track',
		]);

		$tracked = $this->fetch_tracked_files();

		// Avatars: user 2, group 4 (once, despite 2 users + group row), and group 5 (from phpbb_groups only)
		$this->assertSame([
			'testsalt_2.png'	=> strlen('user2-avatar'),
			'testsalt_g4.jpg'	=> strlen('group4-avatar'),
			'testsalt_g5.png'	=> strlen('group5-only-avatar'),
		], $tracked['avatar']);

		// Attachments: attach_with_thumb + thumb_attach_with_thumb + 105 paginated files (missing file skipped)
		$this->assertCount(107, $tracked['attachment']);
		$this->assertSame(strlen('main-attachment-content'), $tracked['attachment']['attach_with_thumb']);
		$this->assertSame(strlen('thumb-content'), $tracked['attachment']['thumb_attach_with_thumb']);
		$this->assertArrayNotHasKey('attach_missing_disk', $tracked['attachment']);
		$this->assertArrayHasKey('paginated_attach_10', $tracked['attachment']);
		$this->assertArrayHasKey('paginated_attach_114', $tracked['attachment']);

		// Backups
		$this->assertSame([
			'backup_1700000099_0123456789abcdef.sql'	=> strlen('-- backup-sql'),
		], $tracked['backup']);
	}

	public function test_storage_track_deduplicate_and_unique_index(): void
	{
		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_attachment',
			'\phpbb\db\migration\data\v400\storage_avatar',
			'\phpbb\db\migration\data\v400\storage_backup',
			'\phpbb\db\migration\data\v400\storage_backup_data',
			'\phpbb\db\migration\data\v400\storage_track',
		]);

		// Simulate pre-existing duplicate rows from an older unpatched storage_track run
		$this->db->sql_multi_insert('phpbb_storage', [
			['file_path' => 'dup_avatar.png', 'storage' => 'avatar', 'filesize' => 42],
			['file_path' => 'dup_avatar.png', 'storage' => 'avatar', 'filesize' => 42],
			['file_path' => 'dup_avatar.png', 'storage' => 'avatar', 'filesize' => 42],
			['file_path' => 'same_name.dat', 'storage' => 'attachment', 'filesize' => 10],
			['file_path' => 'same_name.dat', 'storage' => 'backup', 'filesize' => 20],
		]);
		$this->cache->put('_storage_avatar_numfiles', 999);

		$index_migration = $this->migrator->get_migration('\phpbb\db\migration\data\v400\storage_track_index');
		$this->assertFalse($index_migration->effectively_installed());

		$this->run_migrations([
			'\phpbb\db\migration\data\v400\storage_attachment',
			'\phpbb\db\migration\data\v400\storage_avatar',
			'\phpbb\db\migration\data\v400\storage_backup',
			'\phpbb\db\migration\data\v400\storage_backup_data',
			'\phpbb\db\migration\data\v400\storage_track',
			'\phpbb\db\migration\data\v400\storage_track_deduplicate',
			'\phpbb\db\migration\data\v400\storage_track_index',
		]);

		$this->assertTrue($index_migration->effectively_installed());
		$this->assertFalse($this->cache->get('_storage_avatar_numfiles'));

		$sql = 'SELECT file_id, storage, file_path
			FROM phpbb_storage
			ORDER BY file_id ASC';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$this->assertCount(3, $rows);
		$this->assertSame(1, (int) $rows[0]['file_id']);
		$this->assertSame('dup_avatar.png', $rows[0]['file_path']);

		$this->revert_migration('\phpbb\db\migration\data\v400\storage_track_index');
		$this->assertFalse($index_migration->effectively_installed());
	}

	protected function fetch_backup_filenames(): array
	{
		$sql = 'SELECT filename
			FROM phpbb_backups
			ORDER BY filename ASC';
		$result = $this->db->sql_query($sql);
		$filenames = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$filenames[] = $row['filename'];
		}
		$this->db->sql_freeresult($result);

		return $filenames;
	}

	protected function fetch_tracked_files(): array
	{
		$sql = 'SELECT storage, file_path, filesize
			FROM phpbb_storage
			ORDER BY storage ASC, file_path ASC';
		$result = $this->db->sql_query($sql);
		$tracked = [
			'avatar'		=> [],
			'attachment'	=> [],
			'backup'		=> [],
		];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$this->assertArrayNotHasKey($row['file_path'], $tracked[$row['storage']], 'Duplicate file_path tracked');
			$tracked[$row['storage']][$row['file_path']] = (int) $row['filesize'];
		}
		$this->db->sql_freeresult($result);

		return $tracked;
	}
}
