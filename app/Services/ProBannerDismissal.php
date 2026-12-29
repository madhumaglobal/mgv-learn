<?php

namespace App\Services;

use CodeIgniter\HTTP\IncomingRequest;
use DateTimeImmutable;
use DateTimeZone;

class ProBannerDismissal
{
    public const COOKIE = 'mgv_pro_banner_dismissed_on';

    public function isDismissedForToday(?IncomingRequest $request = null): bool
    {
        $request ??= service('request');

        return $request->getCookie(self::COOKIE) === $this->today();
    }

    public function today(): string
    {
        return $this->now()->format('Y-m-d');
    }

    public function secondsUntilEndOfDay(): int
    {
        $now = $this->now();
        $endOfDay = $now->setTime(23, 59, 59);

        return max(1, $endOfDay->getTimestamp() - $now->getTimestamp());
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(app_timezone()));
    }
}
