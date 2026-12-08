<?php

declare(strict_types=1);

test('стенд живой: список вакансий открывается в браузере', function (): void {
    visit(site('/vacancies/'))->assertSee('Вакансии (14)');
});
