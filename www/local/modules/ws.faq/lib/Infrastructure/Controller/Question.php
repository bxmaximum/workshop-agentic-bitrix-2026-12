<?php

declare(strict_types=1);

namespace Ws\Faq\Infrastructure\Controller;

use Bitrix\Main\Context;
use Bitrix\Main\Engine\Action;
use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Engine\ActionFilter\Attribute\Rule\DisablePrefilters;
use Bitrix\Main\Engine\ActionFilter\Attribute\Rule\HttpMethod;
use Bitrix\Main\Engine\AutoWire\BinderArgumentException;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Error;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Result;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\Validation\Engine\AutoWire\ValidationParameter;
use Bitrix\Main\Web\Cookie;
use Ws\Faq\Infrastructure\Controller\Request\VoteQuestionRequest;
use Ws\Faq\Public\Service\QuestionService;

Loc::loadMessages(__FILE__);

final class Question extends Controller
{
    private const VOTER_COOKIE = 'WS_FAQ_VOTER';
    private const COOKIE_LIFETIME = 31_536_000;
    private const ERROR_INTERNAL = 'WS_FAQ_INTERNAL_ERROR';

    public function getAutoWiredParameters(): array
    {
        return [
            new ValidationParameter(
                VoteQuestionRequest::class,
                fn () => VoteQuestionRequest::createFromRequest($this->getRequest()),
            ),
        ];
    }

    #[HttpMethod([ActionFilter\HttpMethod::METHOD_GET])]
    #[DisablePrefilters([ActionFilter\Authentication::class, ActionFilter\Csrf::class])]
    public function listAction(PageNavigation $nav, QuestionService $service): ?array
    {
        return $this->respond($service->listActive($nav));
    }

    #[HttpMethod([ActionFilter\HttpMethod::METHOD_GET])]
    #[DisablePrefilters([ActionFilter\Authentication::class, ActionFilter\Csrf::class])]
    public function getAction(QuestionService $service, string $code = ''): ?array
    {
        return $this->respond($service->getActiveByCode($code));
    }

    #[HttpMethod([ActionFilter\HttpMethod::METHOD_POST])]
    #[DisablePrefilters([ActionFilter\Authentication::class])]
    public function voteAction(
        VoteQuestionRequest $request,
        QuestionService $service,
        CurrentUser $user,
    ): ?array {
        $userId = (int)$user->getId();
        if ($userId > 0) {
            return $this->respond($service->vote($request->code, $request->value, 'u:' . $userId, $userId));
        }

        $cookie = $this->getRequest()->getCookieRaw(self::VOTER_COOKIE);
        $needsCookie = !is_string($cookie) || !preg_match('/\A[0-9a-f]{32}\z/', $cookie);
        if ($needsCookie) {
            $cookie = bin2hex(random_bytes(16));
        }

        $result = $service->vote($request->code, $request->value, 'g:' . hash('sha256', $cookie), null);
        if ($result->isSuccess() && $needsCookie) {
            $this->setVoterCookie($cookie);
        }

        return $this->respond($result);
    }

    protected function getActionResponse(Action $action): mixed
    {
        try {
            return parent::getActionResponse($action);
        } catch (BinderArgumentException $exception) {
            if ($action->getName() !== 'vote' || $exception->getErrors() === []) {
                throw $exception;
            }

            $this->addLocalizedError(QuestionService::ERROR_VOTE_INVALID);
            return null;
        } catch (\Throwable $exception) {
            $this->writeToLogException($exception);
            $this->addLocalizedError(self::ERROR_INTERNAL);
            return null;
        }
    }

    private function setVoterCookie(string $value): void
    {
        $cookie = (new Cookie(self::VOTER_COOKIE, $value, time() + self::COOKIE_LIFETIME, false))
            ->setDomain('')
            ->setSpread(Cookie::SPREAD_DOMAIN)
            ->setPath('/')
            ->setHttpOnly(true)
            ->setSecure($this->getRequest()->isHttps())
            ->setSameSite('Lax');

        Context::getCurrent()->getResponse()->addCookie($cookie, checkExpires: false);
    }

    private function respond(Result $result): ?array
    {
        if (!$result->isSuccess()) {
            $this->addErrors($result->getErrors());
            return null;
        }

        return $result->getData();
    }

    private function addLocalizedError(string $code): void
    {
        $this->addError(new Error(Loc::getMessage($code) ?? $code, $code));
    }
}
