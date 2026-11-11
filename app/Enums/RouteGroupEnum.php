<?php

declare(strict_types=1);

namespace App\Enums;

enum RouteGroupEnum: string
{
    case USER = 'user';
    case PRODUCT = 'product';

    /**
     * @var string[]
     */
    public const DESCRIPTIONS = [
        self::USER->value => 'Эндпоинты для работы с пользователями',
        self::PRODUCT->value => 'Эндпоинты для работы с продуктами',
    ];
}

/* TODO kpstya
    - добавить RateLimiter
    - установить пакет для аудирования вызываемых роутов */
