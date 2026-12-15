<?php

declare(strict_types=1);

use Workshop\Mcp\SqlGuard;

describe('SqlGuard — первый слой защиты sql_select (без ядра и без MCP SDK)', function () {
    test('пропускает читающие запросы SELECT, SHOW, DESCRIBE, DESC, EXPLAIN', function (string $sql, string $expected) {
        expect(SqlGuard::assertReadOnly($sql))->toBe($expected);
    })->with([
        'простой SELECT с точкой с запятой на конце' => [
            '  SELECT STATUS, COUNT(*) CNT FROM legacy_vacancy_response GROUP BY STATUS;  ',
            'SELECT STATUS, COUNT(*) CNT FROM legacy_vacancy_response GROUP BY STATUS',
        ],
        'SELECT с JOIN и INTERVAL' => [
            'SELECT r.STATUS, COUNT(*) FROM legacy_vacancy_response r JOIN b_iblock_element e ON e.ID = r.VACANCY_ID WHERE r.CREATED >= NOW() - INTERVAL 7 DAY GROUP BY r.STATUS',
            'SELECT r.STATUS, COUNT(*) FROM legacy_vacancy_response r JOIN b_iblock_element e ON e.ID = r.VACANCY_ID WHERE r.CREATED >= NOW() - INTERVAL 7 DAY GROUP BY r.STATUS',
        ],
        'SHOW TABLES' => ['SHOW TABLES', 'SHOW TABLES'],
        'DESCRIBE таблицы' => ['DESCRIBE legacy_vacancy_response', 'DESCRIBE legacy_vacancy_response'],
        'DESC таблицы' => ['DESC legacy_vacancy_stat', 'DESC legacy_vacancy_stat'],
        'EXPLAIN SELECT' => ['EXPLAIN SELECT * FROM legacy_vacancy_stat', 'EXPLAIN SELECT * FROM legacy_vacancy_stat'],
    ]);

    test('отклоняет мутирующие, DDL, мультизапросы, комментарии и DoS-функции', function (string $sql) {
        expect(fn () => SqlGuard::assertReadOnly($sql))->toThrow(InvalidArgumentException::class);
    })->with([
        'пустой запрос' => ['   '],
        'DELETE' => ['DELETE FROM legacy_vacancy_response WHERE STATUS = "SPAM"'],
        'UPDATE' => ['UPDATE legacy_vacancy_stat SET VIEWS = 0'],
        'INSERT' => ['INSERT INTO legacy_vacancy_stat (VACANCY_ID, VIEWS) VALUES (1, 10)'],
        'DROP TABLE' => ['DROP TABLE legacy_vacancy_stat'],
        'ALTER TABLE' => ['ALTER TABLE legacy_vacancy_stat ADD COLUMN X INT'],
        'TRUNCATE' => ['TRUNCATE TABLE legacy_vacancy_response'],
        'мультизапрос через ;' => ['SELECT 1; DROP TABLE legacy_vacancy_stat'],
        'SELECT FOR UPDATE' => ['SELECT * FROM legacy_vacancy_stat FOR UPDATE'],
        'INTO OUTFILE' => ['SELECT * FROM b_user INTO OUTFILE "/tmp/u.txt"'],
        'SLEEP DoS' => ['SELECT SLEEP(10)'],
        'комментарий --' => ['SELECT 1 -- обход'],
        'блочный комментарий /* */' => ['SELECT /* comment */ 1'],
        'комментарий #' => ['SELECT 1 # обход'],
        'SET переменная' => ['SET GLOBAL read_only = OFF'],
        'подзапрос с DELETE' => ['EXPLAIN DELETE FROM legacy_vacancy_response'],
    ]);
});
