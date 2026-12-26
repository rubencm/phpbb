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
* Native database test fixture dataset replacing PHPUnit\DbUnit datasets.
*
* @implements \IteratorAggregate<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}>
*/
class phpbb_database_test_data_set implements \IteratorAggregate
{
	/**
	* @var array<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}>
	*/
	private $tables = [];

	/**
	* @param array<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}> $tables
	*/
	public function __construct(array $tables = [])
	{
		$this->tables = $tables;
	}

	/**
	* Build a dataset from a PHP array mapping table names to row lists.
	*
	* @param array<string, array<int|string, mixed>> $data
	* @return self
	*/
	public static function from_array(array $data): self
	{
		$tables = [];

		foreach ($data as $table_name => $table_def)
		{
			if (!is_string($table_name) || $table_name === '')
			{
				throw new \InvalidArgumentException('Fixture dataset keys must be non-empty table names.');
			}

			if (!is_array($table_def))
			{
				throw new \InvalidArgumentException("Table definition for '{$table_name}' must be an array.");
			}

			if (array_key_exists('columns', $table_def) && array_key_exists('rows', $table_def)
				&& is_array($table_def['columns']) && is_array($table_def['rows']))
			{
				$raw_columns = array_values(array_map('strval', $table_def['columns']));
				$raw_rows = $table_def['rows'];
			}
			else
			{
				$raw_columns = [];
				$raw_rows = $table_def;
			}

			$column_set = [];
			foreach ($raw_columns as $column)
			{
				$column_set[$column] = true;
			}

			foreach ($raw_rows as $row)
			{
				if (!is_array($row))
				{
					throw new \InvalidArgumentException("Each row in '{$table_name}' must be an associative array.");
				}

				foreach ($row as $column => $value)
				{
					$column_set[(string) $column] = true;
				}
			}

			$columns = array_keys($column_set);
			$normalized_rows = [];

			foreach ($raw_rows as $row)
			{
				/** @var array<string, scalar|null> $normalized_row */
				$normalized_row = [];
				foreach ($columns as $column)
				{
					/** @var scalar|null $cell */
					$cell = array_key_exists($column, $row) ? $row[$column] : null;
					$normalized_row[$column] = $cell;
				}
				$normalized_rows[] = $normalized_row;
			}

			$tables[$table_name] = [
				'columns'	=> $columns,
				'rows'		=> $normalized_rows,
			];
		}

		return new self($tables);
	}

	/**
	* Load a dataset from a PHP fixture file returning an array.
	*
	* @param string $path
	* @return self
	*/
	public static function from_php_file(string $path): self
	{
		if (!is_file($path))
		{
			throw new \InvalidArgumentException("Could not find fixture file: {$path}");
		}

		$data = require $path;

		if (!is_array($data))
		{
			throw new \RuntimeException("Fixture file must return an array: {$path}");
		}

		return self::from_array($data);
	}

	/**
	* Load a dataset from a legacy DbUnit <dataset> XML fixture file.
	*
	* @param string $path
	* @return self
	*/
	public static function from_xml_file(string $path): self
	{
		if (!is_file($path))
		{
			throw new \InvalidArgumentException("Could not find xml file: {$path}");
		}

		$contents = file_get_contents($path);
		if ($contents === false)
		{
			throw new \RuntimeException("Could not read xml file: {$path}");
		}

		$previous_errors = libxml_use_internal_errors(true);
		$xml = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_COMPACT | LIBXML_PARSEHUGE);

		if ($xml === false)
		{
			$messages = [];
			foreach (libxml_get_errors() as $error)
			{
				$messages[] = trim($error->message);
			}
			libxml_clear_errors();
			libxml_use_internal_errors($previous_errors);

			throw new \RuntimeException("Invalid XML fixture {$path}: " . implode('; ', $messages));
		}

		libxml_clear_errors();
		libxml_use_internal_errors($previous_errors);

		if ($xml->getName() !== 'dataset')
		{
			throw new \RuntimeException('The root element of an xml data set file must be called <dataset>');
		}

		/** @var array<string, list<string>> $table_columns */
		$table_columns = [];
		/** @var array<string, list<array<string, scalar|null>>> $table_rows */
		$table_rows = [];

		foreach ($xml->table as $table_element)
		{
			$table_name = (string) ($table_element['name'] ?? '');
			if ($table_name === '')
			{
				throw new \RuntimeException('Table elements must include a name attribute specifying the table name.');
			}

			if (!isset($table_columns[$table_name]))
			{
				$table_columns[$table_name] = [];
				$table_rows[$table_name] = [];
			}

			$instance_columns = [];
			foreach ($table_element->column as $column_element)
			{
				$column_name = (string) $column_element;
				if ($column_name === '')
				{
					throw new \RuntimeException("Missing <column> name for table {$table_name}.");
				}

				if (!in_array($column_name, $table_columns[$table_name], true))
				{
					$table_columns[$table_name][] = $column_name;
				}
				$instance_columns[] = $column_name;
			}

			$instance_column_count = count($instance_columns);

			foreach ($table_element->row as $row_element)
			{
				$row_values = [];
				$index = 0;

				foreach ($row_element->children() as $child)
				{
					if ($index >= $instance_column_count)
					{
						throw new \RuntimeException("Row contains more values than the number of columns defined for table {$table_name}.");
					}

					$tag = $child->getName();
					if ($tag === 'value')
					{
						$row_values[$instance_columns[$index]] = (string) $child;
						$index++;
					}
					else if ($tag === 'null')
					{
						$row_values[$instance_columns[$index]] = null;
						$index++;
					}
					else
					{
						throw new \RuntimeException("Unknown element {$tag} in a row element.");
					}
				}

				$table_rows[$table_name][] = $row_values;
			}
		}

		$tables = [];
		foreach ($table_columns as $table_name => $columns)
		{
			$normalized_rows = [];
			foreach ($table_rows[$table_name] as $row)
			{
				$normalized_row = [];
				foreach ($columns as $column)
				{
					$normalized_row[$column] = array_key_exists($column, $row) ? $row[$column] : null;
				}
				$normalized_rows[] = $normalized_row;
			}

			$tables[$table_name] = [
				'columns'	=> $columns,
				'rows'		=> $normalized_rows,
			];
		}

		return new self($tables);
	}

	/**
	* @return list<string>
	*/
	public function get_table_names(): array
	{
		return array_keys($this->tables);
	}

	/**
	* Backward-compatible alias for DbUnit IDataSet::getTableNames().
	*
	* @return list<string>
	*/
	public function getTableNames(): array
	{
		return $this->get_table_names();
	}

	/**
	* @return array<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}>
	*/
	public function get_tables(): array
	{
		return $this->tables;
	}

	/**
	* @param string $table_name
	* @return list<string>
	*/
	public function get_table_columns(string $table_name): array
	{
		if (!isset($this->tables[$table_name]))
		{
			throw new \InvalidArgumentException("{$table_name} is not a table in the current dataset.");
		}

		return $this->tables[$table_name]['columns'];
	}

	/**
	* @param string $table_name
	* @return list<array<string, scalar|null>>
	*/
	public function get_table_rows(string $table_name): array
	{
		if (!isset($this->tables[$table_name]))
		{
			throw new \InvalidArgumentException("{$table_name} is not a table in the current dataset.");
		}

		return $this->tables[$table_name]['rows'];
	}

	/**
	* @return array<string, list<string>>
	*/
	public function get_table_column_map(): array
	{
		$map = [];
		foreach ($this->tables as $table_name => $table_data)
		{
			$map[$table_name] = $table_data['columns'];
		}

		return $map;
	}

	/**
	* Compute the next sequence value for a table column from the dataset rows,
	* or return null if a non-empty dataset omits the sequence column.
	*/
	public function get_next_sequence_value(string $table_name, string $column_name): ?int
	{
		$rows = $this->get_table_rows($table_name);
		if (empty($rows))
		{
			return 1;
		}

		if (!in_array($column_name, $this->get_table_columns($table_name), true))
		{
			return null;
		}

		$max_value = 0;
		foreach ($rows as $row)
		{
			$value = $row[$column_name] ?? null;
			if ($value !== null && is_numeric($value))
			{
				$max_value = max($max_value, (int) $value);
			}
		}

		return $max_value + 1;
	}

	/**
	* Return a new dataset combining this dataset with one or more additional datasets.
	*/
	public function merge(self ...$others): self
	{
		$merged = $this->tables;

		foreach ($others as $other)
		{
			foreach ($other->tables as $table_name => $table_data)
			{
				if (!isset($merged[$table_name]))
				{
					$merged[$table_name] = $table_data;
					continue;
				}

				$columns = $merged[$table_name]['columns'];
				foreach ($table_data['columns'] as $column)
				{
					if (!in_array($column, $columns, true))
					{
						$columns[] = $column;
					}
				}

				$combined_rows = array_merge($merged[$table_name]['rows'], $table_data['rows']);
				$normalized_rows = [];
				foreach ($combined_rows as $row)
				{
					$normalized_row = [];
					foreach ($columns as $column)
					{
						$normalized_row[$column] = array_key_exists($column, $row) ? $row[$column] : null;
					}
					$normalized_rows[] = $normalized_row;
				}

				$merged[$table_name] = [
					'columns'	=> $columns,
					'rows'		=> $normalized_rows,
				];
			}
		}

		return new self($merged);
	}

	/**
	* @return \ArrayIterator<string, array{columns: list<string>, rows: list<array<string, scalar|null>>}>
	*/
	public function getIterator(): \Traversable
	{
		return new \ArrayIterator($this->tables);
	}
}
