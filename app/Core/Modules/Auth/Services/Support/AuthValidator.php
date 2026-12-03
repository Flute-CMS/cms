<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Support;

use Flute\Core\Services\ConfigurationService;
use Nette\Schema\Expect;
use Nette\Schema\Processor;
use Nette\Schema\Schema;
use Nette\Schema\ValidationException;

/**
 * Builds and runs the Nette validation schemas for authentication flows.
 *
 * Pure helper: depends only on the configuration service for validation bounds.
 */
class AuthValidator
{
    private Processor $validationProcessor;

    private ConfigurationService $config;

    public function __construct(ConfigurationService $config)
    {
        $this->validationProcessor = new Processor();
        $this->config = $config;
    }

    /**
     * @param array $data The data to validate.
     * @throws ValidationException
     * @return object{email: string, login: string, name: string, password: string, remember_me: bool}
     */
    public function validateRegistration(array $data): object
    {
        return $this->validationProcessor->process($this->getRegisterValidator(), $data);
    }

    /**
     * @param array $data The data to validate.
     * @throws ValidationException
     * @return object{login: string, password: string, remember_me: bool}
     */
    public function validateAuth(array $data): object
    {
        return $this->validationProcessor->process($this->getAuthValidator(), $data);
    }

    public function getRegisterValidator(): Schema
    {
        return Expect::structure([
            'email' => Expect::email()->required(),
            'login' => Expect::string()
                ->min((int) $this->config->get('auth.validation.login.min_length'))
                ->max((int) $this->config->get('auth.validation.login.max_length'))
                ->required(),
            'name' => Expect::string()
                ->min((int) $this->config->get('auth.validation.name.min_length'))
                ->max((int) $this->config->get('auth.validation.name.max_length'))
                ->required(),
            'password' => Expect::string()
                ->min((int) $this->config->get('auth.validation.password.min_length'))
                ->max((int) $this->config->get('auth.validation.password.max_length'))
                ->required(),
            'remember_me' => Expect::bool()->required(),
        ])->otherItems();
    }

    public function getAuthValidator(): Schema
    {
        return Expect::structure([
            'login' => Expect::string()->required(),
            'password' => Expect::string()->required(),
            'remember_me' => Expect::bool()->required(),
        ])->otherItems();
    }
}
