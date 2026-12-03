<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** The way back into an account when neither the password nor the mailed reset link is at hand. */
final class UserPasswordCommand extends Command
{
    private const MIN_LENGTH = 8;

    public function __construct(
        private readonly AdminUsersService $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('user:password')
            ->setDescription('Sets a new password for a user and signs the account out everywhere.')
            ->addArgument('user', InputArgument::REQUIRED, 'Login, e-mail or id of the user')
            ->addOption('no-2fa', null, InputOption::VALUE_NONE, 'Also turn off two-factor sign-in of the account');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = self::find((string) $input->getArgument('user'));

        if ($user === null) {
            $io->error('No user with this login, e-mail or id.');

            return Command::FAILURE;
        }

        // Asked, never passed as an argument: an argument stays in the shell history and the process list.
        $password = (string) $io->askHidden('New password (at least ' . self::MIN_LENGTH . ' characters)');

        if (mb_strlen($password) < self::MIN_LENGTH) {
            $io->error('The password is shorter than ' . self::MIN_LENGTH . ' characters. Nothing changed.');

            return Command::FAILURE;
        }

        if ((string) $io->askHidden('Repeat it') !== $password) {
            $io->error('The passwords do not match. Nothing changed.');

            return Command::FAILURE;
        }

        $this->users->resetPassword($user, $password);

        if ($input->getOption('no-2fa')) {
            $this->users->resetTwoFactor($user);
        }

        $io->success(sprintf(
            'New password set for %s. The account is signed out on every device%s.',
            (string) ( $user->login ?? $user->email ?? $user->id ),
            $input->getOption('no-2fa') ? ', two-factor sign-in is off' : '',
        ));

        return Command::SUCCESS;
    }

    private static function find(string $who): ?User
    {
        $who = trim($who);
        /** @var UserRepository $users */
        $users = rep(User::class);

        // Temporary-blind like the login: a temporary account must never get a way to sign in.
        return match (true) {
            $who === '' => null,
            default => $users->findByLogin($who) ?? $users->findByEmail($who)
                ?? (
                    ctype_digit($who)
                        ? $users
                            ->select()
                            ->where('id', (int) $who)
                            ->fetchOne()
                        : null
                ),
        };
    }
}
