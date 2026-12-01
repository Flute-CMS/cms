<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Exceptions;

final class IonCubeUnavailableException extends \RuntimeException
{
    public const DOCS_URL = 'https://docs.flute-cms.com/ru/start/requirements#ioncube';

    public function __construct(
        public readonly bool $worker,
    ) {
        parent::__construct(
            $worker
                ? 'Encrypted modules require PHP-FPM. Switch off FrankenPHP worker mode.'
                : 'Encrypted modules require ionCube Loader.',
        );
    }

    public function messageKey(): string
    {
        return $this->worker ? 'admin-marketplace.ioncube.worker' : 'admin-marketplace.ioncube.item_text';
    }
}
