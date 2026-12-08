<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Service;

use Bitrix\Main\Application;

final class FavoriteService
{
    private const SESSION_KEY = 'LEGACY_VACANCY_FAV';

    /**
     * @return list<int>
     */
    public function getIds(): array
    {
        $session = Application::getInstance()->getSession();
        $raw = $session->get(self::SESSION_KEY);
        if (!is_array($raw)) {
            $session->set(self::SESSION_KEY, []);
            return [];
        }

        return array_values(array_map('intval', $raw));
    }

    public function has(int $vacancyId): bool
    {
        return in_array($vacancyId, $this->getIds(), true);
    }

    public function toggle(int $vacancyId): bool
    {
        $ids = $this->getIds();
        $session = Application::getInstance()->getSession();

        if (in_array($vacancyId, $ids, true)) {
            $ids = array_values(array_diff($ids, [$vacancyId]));
            $session->set(self::SESSION_KEY, $ids);
            return false;
        }

        $ids[] = $vacancyId;
        $session->set(self::SESSION_KEY, $ids);

        return true;
    }

    public function count(): int
    {
        return count($this->getIds());
    }
}
