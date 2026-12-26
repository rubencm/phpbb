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

class phpbb_test_framework_database_fixture_loader_test extends phpbb_test_case
{
	public function test_data_set_from_array_and_php_file(): void
	{
		$data_set = phpbb_database_test_data_set::from_array([
			'phpbb_config' => [
				['config_name' => 'foo', 'config_value' => 'bar'],
				['config_name' => 'baz', 'config_value' => 'qux', 'is_dynamic' => 1],
			],
			'phpbb_empty' => [],
		]);

		$this->assertSame(['phpbb_config', 'phpbb_empty'], $data_set->get_table_names());
		$this->assertSame(['config_name', 'config_value', 'is_dynamic'], $data_set->get_table_columns('phpbb_config'));
		$this->assertSame([
			['config_name' => 'foo', 'config_value' => 'bar', 'is_dynamic' => null],
			['config_name' => 'baz', 'config_value' => 'qux', 'is_dynamic' => 1],
		], $data_set->get_table_rows('phpbb_config'));
		$this->assertSame([], $data_set->get_table_columns('phpbb_empty'));
		$this->assertSame([], $data_set->get_table_rows('phpbb_empty'));

		$tmp_file = sys_get_temp_dir() . '/phpbb_fixture_test_' . uniqid('', true) . '.php';
		file_put_contents($tmp_file, "<?php\nreturn ['phpbb_config' => [['config_name' => 'k', 'config_value' => 'v']]];\n");
		try
		{
			$file_data_set = phpbb_database_test_data_set::from_php_file($tmp_file);
			$this->assertSame([['config_name' => 'k', 'config_value' => 'v']], $file_data_set->get_table_rows('phpbb_config'));
		}
		finally
		{
			@unlink($tmp_file);
		}
	}

	public function test_data_set_from_legacy_xml_file(): void
	{
		$xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<dataset>
	<table name="phpbb_config">
		<column>config_name</column>
		<column>config_value</column>
		<row>
			<value>board_name</value>
			<value>phpBB</value>
		</row>
		<row>
			<value>nullable_key</value>
			<null/>
		</row>
	</table>
	<table name="phpbb_empty">
		<column>id</column>
	</table>
</dataset>
XML;

		$tmp_file = sys_get_temp_dir() . '/phpbb_xml_fixture_test_' . uniqid('', true) . '.xml';
		file_put_contents($tmp_file, $xml);
		try
		{
			$data_set = phpbb_database_test_data_set::from_xml_file($tmp_file);
			$this->assertSame(['phpbb_config', 'phpbb_empty'], $data_set->get_table_names());
			$this->assertSame(['config_name', 'config_value'], $data_set->get_table_columns('phpbb_config'));
			$this->assertSame([
				['config_name' => 'board_name', 'config_value' => 'phpBB'],
				['config_name' => 'nullable_key', 'config_value' => null],
			], $data_set->get_table_rows('phpbb_config'));
			$this->assertSame(['id'], $data_set->get_table_columns('phpbb_empty'));
			$this->assertSame([], $data_set->get_table_rows('phpbb_empty'));
		}
		finally
		{
			@unlink($tmp_file);
		}
	}

	public function test_loader_batches_inserts_and_cleans_tables_on_sqlite(): void
	{
		if (!in_array('sqlite', \PDO::getAvailableDrivers(), true))
		{
			$this->markTestSkipped('pdo_sqlite extension is not loaded.');
		}

		$pdo = new \PDO('sqlite::memory:');
		$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
		$pdo->exec('CREATE TABLE phpbb_items (item_id INTEGER PRIMARY KEY, name TEXT, note TEXT)');
		$pdo->exec("INSERT INTO phpbb_items (item_id, name, note) VALUES (99, 'stale', 'remove')");

		$rows = [];
		for ($i = 1; $i <= 5; $i++)
		{
			$rows[] = [
				'item_id'	=> $i,
				'name'		=> 'item_' . $i,
				'note'		=> $i % 2 === 0 ? null : 'odd',
			];
		}

		$loader = new phpbb_database_fixture_loader();
		$loader->execute($pdo, phpbb_database_test_data_set::from_array([
			'phpbb_items' => $rows,
		]));

		$stmt = $pdo->query('SELECT item_id, name, note FROM phpbb_items ORDER BY item_id ASC');
		$this->assertNotFalse($stmt);
		$fetched = $stmt->fetchAll(\PDO::FETCH_ASSOC);
		$this->assertCount(5, $fetched);
		$this->assertSame('item_1', $fetched[0]['name']);
		$this->assertSame('odd', $fetched[0]['note']);
		$this->assertNull($fetched[1]['note']);
	}
}
