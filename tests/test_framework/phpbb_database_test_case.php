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
use Symfony\Component\Yaml\Yaml;

abstract class phpbb_database_test_case extends phpbb_test_case
{
	/** @var string|null Schema file currently loaded into the test database */
	private static $loaded_schema_file;

	/** @var phpbb_database_test_connection_manager|null */
	private static $connection_manager;

	/** @var string|null Cached core migration schema file path */
	private static $core_schema_file;

	/** @var phpbb_database_fixture_loader|null */
	private static $fixture_loader;

	/** @var array<string, phpbb_database_test_data_set> */
	private static $fixture_data_sets = [];

	/** @var \phpbb\db\driver\driver_interface|null */
	private static $shared_db;

	/** @var \Doctrine\DBAL\Connection|null */
	private static $shared_doctrine_db;

	/** @var \phpbb\db\driver\driver_interface|null Primary DBAL connection for the current test */
	private $active_db;

	/** @var \Doctrine\DBAL\Connection|null Primary Doctrine connection for the current test */
	private $active_doctrine_db;

	private $db_connections = [];

	private $shared_db_in_use = false;

	private $shared_doctrine_db_in_use = false;

	/** @var array<string, bool> Tables initialized by the current test's fixture or seed() calls */
	private $initialized_tables = [];

	/** @var array<string, bool> Tables populated via seed() during the current test */
	private $seeded_tables = [];

	/** @var phpbb_database_test_data_set|null */
	protected $fixture_xml_data;

	/** @var string|null */
	protected static $schema_file;

	/**
	 * @var \Doctrine\DBAL\Connection[]
	 */
	private $db_connections_doctrine = [];

	/**
	* Return the fixture dataset for this database test case.
	*
	* Override this method or attach #[database_fixture] attributes; defaults
	* to an empty dataset when a test seeds rows inline via $this->seed().
	*
	* @return phpbb_database_test_data_set|array<string, array<int|string, mixed>>
	*/
	protected function getDataSet()
	{
		return new phpbb_database_test_data_set();
	}

	/**
	* @return array List of extensions that should be set up
	*/
	protected static function setup_extensions()
	{
		return array();
	}

	public static function setUpBeforeClass(): void
	{
		global $phpbb_root_path, $phpEx;

		$setup_extensions = static::setup_extensions();

		if (empty($setup_extensions) && self::$core_schema_file !== null && file_exists(self::$core_schema_file))
		{
			self::$schema_file = self::$core_schema_file;
		}
		else
		{
			$finder = new \phpbb\finder\finder(null, false, $phpbb_root_path, $phpEx);
			$finder->core_path('phpbb/db/migration/data/')
				->suffix('.' . $phpEx);
			if (!empty($setup_extensions))
			{
				$finder->set_extensions($setup_extensions)
					->extension_directory('/migrations');
			}
			$files = $finder->find();

			self::$schema_file = __DIR__ . '/../tmp/' . self::get_schema_hash($files) . '.json';

			if (!file_exists(self::$schema_file))
			{
				$classes = $finder->get_classes_from_files($files);
				file_put_contents(self::$schema_file, json_encode(self::generate_schema($classes)));
			}

			if (empty($setup_extensions))
			{
				self::$core_schema_file = self::$schema_file;
			}
		}

		parent::setUpBeforeClass();
	}

	/**
	 * Generate the database schema defined by the given migrations
	 *
	 * @param array $classes Migration class names
	 * @return array Database schema
	 */
	public static function generate_schema(array $classes): array
	{
		global $phpbb_root_path, $phpEx, $table_prefix;

		// Some migrations inspect the existing tables, so generate against an
		// empty database to not be affected by leftovers in the test database.
		// The driver is only needed to create the connection object, it never
		// connects and therefore does not require the SQLite extension.
		$configuration = new \Doctrine\DBAL\Configuration();
		$configuration->setSchemaManagerFactory(new phpbb_mock_doctrine_empty_schema_manager_factory());
		$doctrine = new \Doctrine\DBAL\Connection([], new \Doctrine\DBAL\Driver\SQLite3\Driver(), $configuration);
		$factory = new \phpbb\db\tools\factory();
		$db_tools = $factory->get($doctrine, true);
		$db_tools->set_table_prefix($table_prefix);

		$schema_generator = new \phpbb\db\migration\schema_generator($classes, new \phpbb\config\config([]), new \phpbb\db\driver\sqlite3(), $db_tools, $phpbb_root_path, $phpEx, $table_prefix, self::get_core_tables());

		return $schema_generator->get_schema();
	}

	/**
	 * Get hash of everything the generated schema depends on, so that the cached
	 * schema file is regenerated whenever any of it changes
	 *
	 * @param array $files Migration files as returned by the finder
	 * @return string SHA1 hash
	 */
	protected static function get_schema_hash(array $files): string
	{
		global $phpbb_root_path, $table_prefix;

		$files = array_keys($files);
		$paths = glob($phpbb_root_path . 'phpbb/db/migration/*.php');
		$paths[] = $phpbb_root_path . 'config/default/container/tables.yml';
		foreach ($files as $file)
		{
			$paths[] = $phpbb_root_path . $file;
		}

		return sha1(serialize([$table_prefix, $files, array_map('sha1_file', $paths)]));
	}

	protected function tearDown(): void
	{
		parent::tearDown();

		if (!empty($this->seeded_tables) && self::$fixture_loader !== null)
		{
			$pdo = $this->get_connection_manager()->get_pdo();
			if ($pdo !== null)
			{
				$cleanup_set = phpbb_database_test_data_set::from_array(
					array_fill_keys(array_keys($this->seeded_tables), [])
				);
				self::$fixture_loader->execute($pdo, $cleanup_set);
				$this->get_connection_manager(true)->post_setup_synchronisation($cleanup_set);
			}
			$this->seeded_tables = [];
		}

		$this->fixture_xml_data = null;
		$this->active_db = null;
		$this->active_doctrine_db = null;
		$this->shared_db_in_use = false;
		$this->shared_doctrine_db_in_use = false;

		if (self::$shared_db !== null)
		{
			if (!self::$shared_db->get_db_connect_id() || self::$shared_db->transaction || self::$shared_db->transactions > 0 || self::$shared_db->sql_error_triggered)
			{
				if (self::$shared_db->transaction || self::$shared_db->transactions > 0)
				{
					@self::$shared_db->sql_transaction('rollback');
				}
				@self::$shared_db->sql_close();
				self::$shared_db = null;
			}
			else
			{
				self::$shared_db->sql_return_on_error(false);
				self::$shared_db->num_queries = [
					'cached'	=> 0,
					'normal'	=> 0,
					'total'		=> 0,
				];
				self::$shared_db->sql_time = 0;
				self::$shared_db->open_queries = [];
			}
		}

		if (self::$shared_doctrine_db !== null && self::$shared_doctrine_db->isTransactionActive())
		{
			try
			{
				self::$shared_doctrine_db->rollBack();
			}
			catch (\Throwable $e)
			{
			}
			self::$shared_doctrine_db->close();
			self::$shared_doctrine_db = null;
		}

		// Close any extra database connections opened during this test
		if (!empty($this->db_connections))
		{
			foreach ($this->db_connections as $db)
			{
				$db->sql_close();
			}
			$this->db_connections = [];
		}

		if (!empty($this->db_connections_doctrine))
		{
			foreach ($this->db_connections_doctrine as $db)
			{
				$db->close();
			}
			$this->db_connections_doctrine = [];
		}
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->initialized_tables = [];
		$this->seeded_tables = [];
		$pdo = $this->ensure_connected();
		$raw_data_set = $this->getDataSet();
		$data_set = is_array($raw_data_set)
			? phpbb_database_test_data_set::from_array($raw_data_set)
			: $raw_data_set;

		$attribute_data_set = $this->resolve_attribute_fixtures();
		if ($attribute_data_set !== null)
		{
			$data_set = $data_set->merge($attribute_data_set);
		}

		foreach ($data_set->get_table_names() as $table_name)
		{
			$this->initialized_tables[$table_name] = true;
		}

		$this->fixture_xml_data = $data_set;

		if (self::$fixture_loader === null)
		{
			self::$fixture_loader = new phpbb_database_fixture_loader();
		}

		self::$fixture_loader->execute($pdo, $data_set);
		$this->get_connection_manager(true)->post_setup_synchronisation($data_set);
	}

	/**
	* Seed one row or a list of rows into $table inside a test method.
	*
	* If $table was not already initialized by this test's fixture or an earlier
	* seed() call, any leftover rows from previous tests are cleared first.
	*
	* @param string $table
	* @param array<int|string, mixed> $rows Single associative row or list of rows
	*/
	public function seed(string $table, array $rows): void
	{
		$normalized_rows = (!empty($rows) && !array_is_list($rows)) ? [$rows] : $rows;
		$data_set = phpbb_database_test_data_set::from_array([
			$table => $normalized_rows,
		]);

		if (self::$fixture_loader === null)
		{
			self::$fixture_loader = new phpbb_database_fixture_loader();
		}

		$pdo = $this->ensure_connected();
		if (!isset($this->initialized_tables[$table]))
		{
			self::$fixture_loader->execute($pdo, $data_set);
			$this->initialized_tables[$table] = true;
		}
		else
		{
			self::$fixture_loader->insert($pdo, $data_set);
		}

		$this->seeded_tables[$table] = true;
		$this->get_connection_manager(true)->post_setup_synchronisation($data_set);
	}

	/**
	* Resolve any #[database_fixture] attributes on the test class or current method.
	*/
	private function resolve_attribute_fixtures(): ?phpbb_database_test_data_set
	{
		$reflection_class = new \ReflectionClass($this);
		$attributes = $reflection_class->getAttributes(database_fixture::class);

		$method_name = $this->name();
		if ($method_name !== '' && $reflection_class->hasMethod($method_name))
		{
			$attributes = array_merge(
				$attributes,
				$reflection_class->getMethod($method_name)->getAttributes(database_fixture::class)
			);
		}

		if (empty($attributes))
		{
			return null;
		}

		$class_file = $reflection_class->getFileName();
		$base_dir = $class_file !== false ? dirname($class_file) : '';
		$data_sets = [];

		foreach ($attributes as $attribute)
		{
			$instance = $attribute->newInstance();
			foreach ($instance->paths as $path)
			{
				$resolved_path = (!is_file($path) && $base_dir !== '')
					? $base_dir . '/' . ltrim($path, '/')
					: $path;

				$data_sets[] = str_ends_with($resolved_path, '.php')
					? $this->createFixtureDataSet($resolved_path)
					: $this->createXMLDataSet($resolved_path);
			}
		}

		if (empty($data_sets))
		{
			return null;
		}

		$first = array_shift($data_sets);

		return empty($data_sets) ? $first : $first->merge(...$data_sets);
	}

	/**
	* Performs synchronisations for a given table/column set on the database
	*
	* @param	array	$table_column_map		Information about the tables/columns to synchronise
	*
	* @return null
	*/
	protected function database_synchronisation($table_column_map)
	{
		$this->get_connection_manager(true)->database_synchronisation($table_column_map);
	}

	/**
	* Create a dataset from a PHP fixture file returning an array.
	*
	* @param string $path Path to PHP fixture file
	* @return phpbb_database_test_data_set
	*/
	public function createFixtureDataSet(string $path): phpbb_database_test_data_set
	{
		$canonical_path = realpath($path) ?: $path;
		$cache_key = 'php:' . $canonical_path;
		if (!isset(self::$fixture_data_sets[$cache_key]))
		{
			self::$fixture_data_sets[$cache_key] = phpbb_database_test_data_set::from_php_file($canonical_path);
		}

		$this->fixture_xml_data = self::$fixture_data_sets[$cache_key];

		return $this->fixture_xml_data;
	}

	/**
	* Create a dataset from an inline PHP array.
	*
	* @param array<string, array<int|string, mixed>> $data
	* @return phpbb_database_test_data_set
	*/
	public function createArrayDataSet(array $data): phpbb_database_test_data_set
	{
		$this->fixture_xml_data = phpbb_database_test_data_set::from_array($data);

		return $this->fixture_xml_data;
	}

	/**
	* Create XML dataset for insertion into database.
	*
	* @param string $path Path to fixture XML
	* @return phpbb_database_test_data_set
	*/
	public function createXMLDataSet($path): phpbb_database_test_data_set
	{
		$canonical_path = realpath($path) ?: $path;
		$cache_key = 'xml:' . $canonical_path;
		if (!isset(self::$fixture_data_sets[$cache_key]))
		{
			self::$fixture_data_sets[$cache_key] = phpbb_database_test_data_set::from_xml_file($canonical_path);
		}

		$this->fixture_xml_data = self::$fixture_data_sets[$cache_key];

		return $this->fixture_xml_data;
	}

	public function get_database_config()
	{
		$config = phpbb_test_case_helpers::get_test_config();

		if (!isset($config['dbms']))
		{
			$this->markTestSkipped('Missing test_config.php: See first error.');
		}

		return $config;
	}

	protected function get_connection_manager(bool $connect = false): phpbb_database_test_connection_manager
	{
		if (self::$connection_manager === null)
		{
			self::$connection_manager = $this->create_connection_manager($this->get_database_config());
		}

		if ($connect && self::$connection_manager->get_pdo() === null)
		{
			self::$connection_manager->connect();
		}

		return self::$connection_manager;
	}

	protected function ensure_connected(): \PDO
	{
		$manager = $this->get_connection_manager();

		if (self::$loaded_schema_file === null || self::$loaded_schema_file !== self::$schema_file)
		{
			if (self::$shared_db !== null)
			{
				@self::$shared_db->sql_close();
				self::$shared_db = null;
			}
			if (self::$shared_doctrine_db !== null)
			{
				self::$shared_doctrine_db->close();
				self::$shared_doctrine_db = null;
			}

			$manager->recreate_db();
			$manager->connect();
			$db = $this->new_dbal();
			$doctrine = $this->new_doctrine_dbal();
			$manager->load_schema($db, $doctrine, self::$schema_file);
			$this->shared_db_in_use = false;
			$this->shared_doctrine_db_in_use = false;
			self::$loaded_schema_file = self::$schema_file;
		}
		else if ($manager->get_pdo() === null)
		{
			$manager->connect();
		}

		/** @var \PDO $pdo */
		$pdo = $manager->get_pdo();

		return $pdo;
	}

	/**
	* Return the primary phpBB DBAL connection for the current test,
	* reusing it across helpers and assertions within the same test.
	*/
	public function get_db(): \phpbb\db\driver\driver_interface
	{
		if ($this->active_db !== null && $this->active_db->get_db_connect_id() && !$this->active_db->sql_error_triggered)
		{
			return $this->active_db;
		}

		return $this->new_dbal();
	}

	/**
	* Return the primary Doctrine DBAL connection for the current test.
	*/
	public function get_doctrine_db(): \Doctrine\DBAL\Connection
	{
		if ($this->active_doctrine_db !== null)
		{
			return $this->active_doctrine_db;
		}

		return $this->new_doctrine_dbal();
	}

	public function new_dbal() : \phpbb\db\driver\driver_interface
	{
		$config = $this->get_database_config();

		// SQLite3 holds file-level read locks until unfreed SQLite3Result cursors are closed in tearDown()
		if (strpos($config['dbms'], 'sqlite3') === false && !$this->shared_db_in_use)
		{
			if (self::$shared_db === null || !self::$shared_db->get_db_connect_id())
			{
				/** @var \phpbb\db\driver\driver_interface $shared_db */
				$shared_db = new $config['dbms']();
				$shared_db->sql_connect($config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);
				self::$shared_db = $shared_db;
			}

			$this->shared_db_in_use = true;
			$this->active_db ??= self::$shared_db;
			return self::$shared_db;
		}

		/** @var \phpbb\db\driver\driver_interface $db */
		$db = new $config['dbms']();
		$db->sql_connect($config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);

		$this->db_connections[] = $db;
		$this->active_db ??= $db;

		return $db;
	}

	public function new_doctrine_dbal(): \Doctrine\DBAL\Connection
	{
		$config = $this->get_database_config();

		if (strpos($config['dbms'], 'sqlite3') === false && !$this->shared_doctrine_db_in_use)
		{
			if (self::$shared_doctrine_db === null)
			{
				self::$shared_doctrine_db = \phpbb\db\doctrine\connection_factory::get_connection_from_params($config['dbms'], $config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);
			}

			$this->shared_doctrine_db_in_use = true;
			$this->active_doctrine_db ??= self::$shared_doctrine_db;
			return self::$shared_doctrine_db;
		}

		$db = \phpbb\db\doctrine\connection_factory::get_connection_from_params($config['dbms'], $config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);
		$this->db_connections_doctrine[] = $db;
		$this->active_doctrine_db ??= $db;

		return $db;
	}

	public function assertSqlResultEquals($expected, $sql, $message = '')
	{
		$db = $this->get_db();

		$result = $db->sql_query($sql);
		$rows = $db->sql_fetchrowset($result);
		$db->sql_freeresult($result);

		$this->assertEquals($expected, $rows, $message);
	}

	/**
	* Assert that at least one row matching $criteria exists in $table.
	*
	* @param string $table
	* @param array<string, scalar|null> $criteria
	* @param string $message
	*/
	public function assertDatabaseHas(string $table, array $criteria, string $message = ''): void
	{
		$count = $this->count_database_rows($table, $criteria);
		$default_message = sprintf(
			'Failed asserting that table "%s" contains a row matching %s.',
			$table,
			json_encode($criteria)
		);

		$this->assertGreaterThan(0, $count, $message !== '' ? $message : $default_message);
	}

	/**
	* Assert that no row matching $criteria exists in $table.
	*
	* @param string $table
	* @param array<string, scalar|null> $criteria
	* @param string $message
	*/
	public function assertDatabaseMissing(string $table, array $criteria, string $message = ''): void
	{
		$count = $this->count_database_rows($table, $criteria);
		$default_message = sprintf(
			'Failed asserting that table "%s" does not contain a row matching %s.',
			$table,
			json_encode($criteria)
		);

		$this->assertSame(0, $count, $message !== '' ? $message : $default_message);
	}

	/**
	* Assert that $table contains exactly $expected rows (optionally filtered by $criteria).
	*
	* @param string $table
	* @param int $expected
	* @param array<string, scalar|null> $criteria
	* @param string $message
	*/
	public function assertDatabaseRowCount(string $table, int $expected, array $criteria = [], string $message = ''): void
	{
		$actual = $this->count_database_rows($table, $criteria);
		$default_message = sprintf(
			'Failed asserting that table "%s" contains %d row(s); found %d.',
			$table,
			$expected,
			$actual
		);

		$this->assertSame($expected, $actual, $message !== '' ? $message : $default_message);
	}

	/**
	* Count rows in $table matching optional column => value criteria.
	*
	* @param string $table
	* @param array<string, scalar|null> $criteria
	*/
	private function count_database_rows(string $table, array $criteria = []): int
	{
		$db = $this->get_db();
		$conditions = [];
		$non_null = [];

		foreach ($criteria as $column => $value)
		{
			if ($value === null)
			{
				$conditions[] = $column . ' IS NULL';
			}
			else
			{
				$non_null[$column] = $value;
			}
		}

		if (!empty($non_null))
		{
			$conditions[] = $db->sql_build_array('SELECT', $non_null);
		}

		$sql = 'SELECT COUNT(*) AS row_count FROM ' . $table;
		if (!empty($conditions))
		{
			$sql .= ' WHERE ' . implode(' AND ', $conditions);
		}

		$result = $db->sql_query($sql);
		$count = (int) $db->sql_fetchfield('row_count');
		$db->sql_freeresult($result);

		return $count;
	}

	protected function create_connection_manager($config)
	{
		return new phpbb_database_test_connection_manager($config);
	}

	/** array_diff() does not corretly compare multidimensionsl arrays
	 *  This solution used for that https://www.codeproject.com/Questions/780780/PHP-Finding-differences-in-two-multidimensional-ar
	 */
	function array_diff_assoc_recursive($array1, $array2)
	{
		$difference = array();
		foreach ($array1 as $key => $value)
		{
			if (is_array($value))
			{
				if (!isset($array2[$key]))
				{
					$difference[$key] = $value;
				}
				else if (!is_array($array2[$key]))
				{
					$difference[$key] = $value;
				}
				else
				{
					$new_diff = $this->array_diff_assoc_recursive($value, $array2[$key]);
					if (!empty($new_diff))
					{
						$difference[$key] = $new_diff;
					}
				}
			}
			else if (!isset($array2[$key]) || $array2[$key] != $value)
			{
				$difference[$key] = $value;
			}
		}
		return $difference;
	}

	public function assert_array_content_equals($one, $two)
	{
		// one-way comparison is not enough!
		if (count($this->array_diff_assoc_recursive($one, $two)) || count($this->array_diff_assoc_recursive($two, $one)))
		{
			// get a nice error message
			$this->assertEquals($one, $two);
		}
		else
		{
			// increase assertion count
			$this->assertTrue(true);
		}
	}

	public static function get_core_tables() : array
	{
		global $phpbb_root_path, $table_prefix;

		static $core_tables = [];

		if (empty($core_tables))
		{
			$tables_yml_data = Yaml::parseFile($phpbb_root_path . '/config/default/container/tables.yml', Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);

			foreach ($tables_yml_data['parameters'] as $parameter => $table)
			{
				$core_tables[str_replace('tables.', '', $parameter)] = str_replace('%core.table_prefix%', $table_prefix, $table);
			}
		}

		return $core_tables;
	}
}
