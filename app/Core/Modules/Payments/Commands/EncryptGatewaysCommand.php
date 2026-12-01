<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Commands;

use Flute\Core\Database\Entities\PaymentGateway;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Re-encrypts gateway rows whose `additional` is still plaintext JSON: the payment path must not write during a customer's payment.
 */
final class EncryptGatewaysCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('payments:encrypt-gateways')->setDescription(
            'Encrypts payment gateway credentials that are still stored as plaintext JSON.',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $encrypted = 0;
        $failed = 0;

        foreach (PaymentGateway::findAll() as $gateway) {
            if (!self::isPlaintextJson($gateway->additional)) {
                continue;
            }

            try {
                $gateway->setSettings(json_decode($gateway->additional, true));

                if (self::isPlaintextJson($gateway->additional)) {
                    throw new \RuntimeException('encryption returned plaintext');
                }

                $gateway->saveOrFail();
                $encrypted++;
            } catch (Throwable $e) {
                $failed++;
                $io->warning("Gateway {$gateway->adapter}: {$e->getMessage()}");
            }
        }

        $io->success("Encrypted {$encrypted} gateway config(s), {$failed} failed.");

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    public static function isPlaintextJson(string $raw): bool
    {
        $decoded = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE && is_array($decoded);
    }
}
