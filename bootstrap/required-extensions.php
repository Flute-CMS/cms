<?php

declare(strict_types = 1);

/**
 * PHP extensions the site does not run without. The root setup page reads this before an autoloader
 * exists and the install wizard reads it too, so it stays a plain list.
 *
 * @return list<string>
 */
return [
    'bcmath',
    'ctype',
    'curl',
    'fileinfo',
    'filter',
    'gd',
    'gmp',
    'iconv',
    'intl',
    'json',
    'mbstring',
    'openssl',
    'pdo',
    'sodium',
    'tokenizer',
    'xml',
    'zip',
];
