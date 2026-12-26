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

/**
* Native clean-insert database fixture loader across all supported phpBB DBMSs.
*/
class phpbb_database_fixture_loader
{
	/** @var \WeakMap<\PDO, bool> */
	private $mysql_is_innodb;

	/** @var \WeakMap<\PDO, array<string, string|null>> */
	private $mssql_identity_columns;

	public function __construct()
	{
		$this->mysql_is_innodb = new \WeakMap();
		$this->mssql_identity_columns = new \WeakMap();
	}

	/**
	* Clean all tables in the dataset and insert their fixture rows.
	*/
	public function execute(\PDO $pdo, phpbb_database_test_data_set $data_set): void
	{
		$tables = $data_set->get_tables();
		if (empty($tables))
		{
			return;
		}

		$driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

		if ($driver === 'mysql')
		{
			$this->execute_mysql($pdo, $driver, $tables);
			return;
		}

		if (in_array($driver, ['sqlsrv', 'dblib', 'odbc'], true))
		{
			$this->execute_mssql($pdo, $driver, $tables);
			return;
		}

		$reverse_table_names = array_reverse(array_keys($tables));

		$pdo->beginTransaction();
		try
		{
			foreach ($reverse_table_names as $table_name)
			{
				$pdo->exec('DELETE FROM ' . $this->quote_identifier($driver, $table_name));
			}

			$this->insert_rows($pdo, $driver, $tables, false);
			$pdo->commit();
		}
		catch (\Throwable $e)
		{
			if ($pdo->inTransaction())
			{
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	* Insert dataset rows without clearing existing rows in the target tables.
	*/
	public function insert(\PDO $pdo, phpbb_database_test_data_set $data_set): void
	{
		$tables = $data_set->get_tables();
		if (empty($tables))
		{
			return;
		}

		$driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
		$is_mssql = in_array($driver, ['sqlsrv', 'dblib', 'odbc'], true);

		$pdo->beginTransaction();
		try
		{
			$this->insert_rows($pdo, $driver, $tables, $is_mssql);
			$pdo->commit();
		}
		catch (\Throwable $e)
		{
			if ($pdo->inTransaction())
			{
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	* Execute TRUNCATE TABLE followed by transactional batched INSERT on MSSQL.
	*
	* @param \PDO $pdo
	* @param string $driver
	* @param array<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}> $tables
	*/
	private function execute_mssql(\PDO $pdo, string $driver, array $tables): void
	{
		foreach (array_reverse(array_keys($tables)) as $table_name)
		{
			$pdo->exec('TRUNCATE TABLE ' . $this->quote_identifier($driver, $table_name));
		}

		$pdo->beginTransaction();
		try
		{
			$this->insert_rows($pdo, $driver, $tables, true);
			$pdo->commit();
		}
		catch (\Throwable $e)
		{
			if ($pdo->inTransaction())
			{
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	* Execute transactional DELETE + selective AUTO_INCREMENT reset on InnoDB,
	* or TRUNCATE TABLE + batched INSERT on non-transactional engines (MyISAM).
	*
	* @param \PDO $pdo
	* @param string $driver
	* @param array<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}> $tables
	*/
	private function execute_mysql(\PDO $pdo, string $driver, array $tables): void
	{
		$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
		$reverse_table_names = array_reverse(array_keys($tables));

		try
		{
			if (!$this->is_mysql_innodb($pdo))
			{
				foreach ($reverse_table_names as $table_name)
				{
					$pdo->exec('TRUNCATE TABLE ' . $this->quote_identifier($driver, $table_name));
				}

				$this->insert_rows($pdo, $driver, $tables, false);
				return;
			}

			$pdo->beginTransaction();
			try
			{
				foreach ($reverse_table_names as $table_name)
				{
					$pdo->exec('DELETE FROM ' . $this->quote_identifier($driver, $table_name));
				}
				$pdo->commit();
			}
			catch (\Throwable $e)
			{
				if ($pdo->inTransaction())
				{
					$pdo->rollBack();
				}
				throw $e;
			}

			$stmt = $pdo->query('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND AUTO_INCREMENT > 1');
			if ($stmt !== false)
			{
				foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $dirty_table)
				{
					$dirty_table = (string) $dirty_table;
					if (isset($tables[$dirty_table]))
					{
						$pdo->exec('ALTER TABLE ' . $this->quote_identifier($driver, $dirty_table) . ' AUTO_INCREMENT = 1');
					}
				}
			}

			$pdo->beginTransaction();
			try
			{
				$this->insert_rows($pdo, $driver, $tables, false);
				$pdo->commit();
			}
			catch (\Throwable $e)
			{
				if ($pdo->inTransaction())
				{
					$pdo->rollBack();
				}
				throw $e;
			}
		}
		finally
		{
			$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
		}
	}

	/**
	* Check whether the MySQL/MariaDB connection uses InnoDB by default.
	*/
	private function is_mysql_innodb(\PDO $pdo): bool
	{
		if (!isset($this->mysql_is_innodb[$pdo]))
		{
			$stmt = $pdo->query('SELECT @@default_storage_engine');
			$engine = $stmt !== false ? strtolower((string) $stmt->fetchColumn()) : '';
			$this->mysql_is_innodb[$pdo] = ($engine === 'innodb');
		}

		return $this->mysql_is_innodb[$pdo];
	}

	/**
	* Look up the lowercase identity column name for an MSSQL table, or null if none.
	*/
	private function get_mssql_identity_column(\PDO $pdo, string $table_name): ?string
	{
		if (!isset($this->mssql_identity_columns[$pdo]))
		{
			$identity_map = [];
			$sql = 'SELECT t.name AS table_name, c.name AS identity_column
				FROM sys.tables t
				LEFT JOIN sys.identity_columns c ON c.object_id = t.object_id';
			$stmt = $pdo->query($sql);
			if ($stmt !== false)
			{
				while ($row = $stmt->fetch(\PDO::FETCH_ASSOC))
				{
					$name = strtolower((string) $row['table_name']);
					$identity_map[$name] = $row['identity_column'] !== null ? strtolower((string) $row['identity_column']) : null;
				}
			}
			$this->mssql_identity_columns[$pdo] = $identity_map;
		}

		$lookup_table = strtolower($table_name);
		$identity_map = $this->mssql_identity_columns[$pdo];

		if (!array_key_exists($lookup_table, $identity_map))
		{
			$sql = 'SELECT c.name AS identity_column
				FROM sys.tables t
				LEFT JOIN sys.identity_columns c ON c.object_id = t.object_id
				WHERE LOWER(t.name) = ?';
			$stmt = $pdo->prepare($sql);
			$stmt->execute([$lookup_table]);
			$row = $stmt->fetch(\PDO::FETCH_ASSOC);
			if ($row !== false)
			{
				$identity_map[$lookup_table] = $row['identity_column'] !== null ? strtolower((string) $row['identity_column']) : null;
				$this->mssql_identity_columns[$pdo] = $identity_map;
			}
		}

		return $identity_map[$lookup_table] ?? null;
	}

	/**
	* Insert all non-empty tables using multi-row batched prepared statements.
	*
	* @param \PDO $pdo
	* @param string $driver
	* @param array<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}> $tables
	* @param bool $is_mssql
	*/
	private function insert_rows(\PDO $pdo, string $driver, array $tables, bool $is_mssql): void
	{
		foreach ($tables as $table_name => $table_data)
		{
			$rows = $table_data['rows'];
			$row_count = count($rows);
			if ($row_count === 0)
			{
				continue;
			}

			$columns = $table_data['columns'];
			$toggle_identity = false;
			$add_mssqlindex = false;

			if ($is_mssql)
			{
				$identity_column = $this->get_mssql_identity_column($pdo, $table_name);
				if ($identity_column !== null)
				{
					$lower_columns = array_map('strtolower', $columns);
					if (in_array($identity_column, $lower_columns, true))
					{
						$toggle_identity = true;
					}
					else if ($identity_column === 'mssqlindex')
					{
						$columns[] = 'mssqlindex';
						$add_mssqlindex = true;
						$toggle_identity = true;
					}
				}
			}

			$column_count = count($columns);
			if ($column_count === 0)
			{
				throw new \RuntimeException("Rows requested for insert into '{$table_name}', but no columns provided.");
			}

			$quoted_table = $this->quote_identifier($driver, $table_name);
			$quoted_columns = [];
			foreach ($columns as $column)
			{
				$quoted_columns[] = $this->quote_identifier($driver, $column);
			}
			$columns_sql = implode(', ', $quoted_columns);
			$single_row_placeholders = '(' . implode(', ', array_fill(0, $column_count, '?')) . ')';

			$max_batch_rows = $driver === 'oci' ? 1 : max(1, min(250, intdiv(500, $column_count)));

			if ($toggle_identity)
			{
				$pdo->exec('SET IDENTITY_INSERT ' . $quoted_table . ' ON');
			}

			try
			{
				$cached_stmt = null;
				$cached_stmt_rows = 0;

				for ($offset = 0; $offset < $row_count; $offset += $max_batch_rows)
				{
					$batch_rows = array_slice($rows, $offset, $max_batch_rows);
					$batch_count = count($batch_rows);

					if ($cached_stmt === null || $cached_stmt_rows !== $batch_count)
					{
						$values_sql = implode(', ', array_fill(0, $batch_count, $single_row_placeholders));
						$query = 'INSERT INTO ' . $quoted_table . ' (' . $columns_sql . ') VALUES ' . $values_sql;
						$cached_stmt = $pdo->prepare($query);
						$cached_stmt_rows = $batch_count;
					}

					$args = [];
					foreach ($batch_rows as $batch_idx => $row)
					{
						foreach ($columns as $column_name)
						{
							if ($add_mssqlindex && $column_name === 'mssqlindex')
							{
								$args[] = $offset + $batch_idx + 1;
							}
							else
							{
								$args[] = $row[$column_name] ?? null;
							}
						}
					}

					$cached_stmt->execute($args);
				}
			}
			finally
			{
				if ($toggle_identity)
				{
					$pdo->exec('SET IDENTITY_INSERT ' . $quoted_table . ' OFF');
				}
			}
		}
	}

	/**
	* Quote a SQL table or column identifier for the active PDO driver.
	*/
	private function quote_identifier(string $driver, string $identifier): string
	{
		switch ($driver)
		{
			case 'mysql':
				return '`' . str_replace('`', '``', $identifier) . '`';

			case 'sqlsrv':
			case 'dblib':
			case 'odbc':
				return '[' . str_replace(']', ']]', $identifier) . ']';

			case 'oci':
				return $identifier;

			default:
				return '"' . str_replace('"', '""', $identifier) . '"';
		}
	}
}
