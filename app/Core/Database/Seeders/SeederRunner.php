<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders;

final class SeederRunner
{
    /**
     * Order matters: permissions must exist before roles/aliases reference them.
     *
     * @var array<int,class-string<SeederInterface>>
     */
    private const SEEDERS = [
        CorePermissionsSeeder::class,
        CoreRolesSeeder::class,
        NicknameStylesSeeder::class,
    ];

    /**
     * @return array<int,string> class names of the seeders that ran
     */
    public function run(): array
    {
        $ran = [];

        foreach (self::SEEDERS as $seederClass) {
            $seeder = app($seederClass);
            $seeder->run();
            $ran[] = $seederClass;
        }

        return $ran;
    }
}
