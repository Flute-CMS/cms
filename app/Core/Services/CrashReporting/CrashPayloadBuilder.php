<?php

declare(strict_types = 1);

namespace Flute\Core\Services\CrashReporting;

class CrashPayloadBuilder
{
    private const MAX_TRACE_FRAMES = 15;

    public function __construct(
        private SensitiveDataScrubber $scrubber,
        private CrashEnvironmentCollector $environment,
    ) {
    }

    public function buildPayload(\Throwable $e, array $context, string $fingerprint): array
    {
        $payload = [
            'exception_class' => get_class($e),
            'message' => $this->scrubber->scrubString($e->getMessage()),
            'code' => $e->getCode(),
            'file' => CrashPaths::relativePath($e->getFile()),
            'line' => $e->getLine(),
            'trace' => $this->buildTrace($e),
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'cms_version' => CrashPaths::getCmsVersion(),
            'modules' => $this->environment->getModulesList() ?: new \stdClass(),
            'themes' => $this->environment->getThemesList() ?: new \stdClass(),
            'url_path' => CrashPaths::safeUrlPath(),
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'fingerprint' => $fingerprint,
            'timestamp' => date('c'),
            'source' => (string) ( $context['source'] ?? 'unknown' ),
            'environment' => $this->environment->collectEnvironment(),
            'request' => $this->environment->collectSafeRequestInfo(),
        ];

        $previous = $this->buildPreviousChain($e);
        if (!empty($previous)) {
            $payload['previous'] = $previous;
        }

        $snippet = $this->extractCodeSnippet($e->getFile(), $e->getLine());
        if ($snippet !== null) {
            $payload['code_snippet'] = $snippet;
        }

        return $payload;
    }

    public function buildTrace(\Throwable $e): array
    {
        $frames = [];
        $trace = $e->getTrace();
        $limit = min(count($trace), self::MAX_TRACE_FRAMES);

        for ($i = 0; $i < $limit; $i++) {
            if (!isset($trace[$i]) || !is_array($trace[$i])) {
                continue;
            }
            $frame = $trace[$i];

            $entry = [
                'file' => CrashPaths::relativePath((string) ( $frame['file'] ?? '' )),
                'line' => (int) ( $frame['line'] ?? 0 ),
                'class' => isset($frame['class']) && is_string($frame['class']) ? $frame['class'] : null,
                'function' => isset($frame['function']) && is_string($frame['function']) ? $frame['function'] : null,
                'type' => isset($frame['type']) && is_string($frame['type']) ? $frame['type'] : null,
                'call' => $this->formatCall($frame),
            ];

            if (isset($frame['args']) && is_array($frame['args'])) {
                $entry['args'] = $this->summarizeArgs($frame['args']);
            }

            $frames[] = $entry;
        }

        return $frames;
    }

    public function formatCall(array $frame): string
    {
        $class = isset($frame['class']) && is_string($frame['class']) ? $frame['class'] : '';
        $function = isset($frame['function']) && is_string($frame['function']) ? $frame['function'] : '???';
        $type = isset($frame['type']) && is_string($frame['type']) ? $frame['type'] : '';

        if ($class !== '') {
            return $class . $type . $function . '()';
        }

        return $function . '()';
    }

    public function summarizeArgs(array $args, int $depth = 0): array
    {
        if ($depth > 2) {
            return ['...'];
        }

        $result = [];
        $maxArgs = 8;

        foreach (array_slice($args, 0, $maxArgs) as $arg) {
            $result[] = $this->describeValue($arg, $depth);
        }

        if (count($args) > $maxArgs) {
            $result[] = '... +' . ( count($args) - $maxArgs ) . ' more';
        }

        return $result;
    }

    public function describeValue(mixed $value, int $depth = 0): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        // Positional secrets (passwords, RCON keys) carry no key to scrub by: a string argument leaves only its length.
        if (is_string($value)) {
            return 'string(' . strlen($value) . ')';
        }
        if (is_array($value)) {
            $count = count($value);
            if ($count === 0) {
                return 'array(0)';
            }
            if ($depth < 2) {
                $isAssoc = !array_is_list($value);
                $preview = [];
                $shown = 0;
                foreach ($value as $k => $v) {
                    if ($shown >= 3) {
                        break;
                    }
                    $key = (string) $k;
                    $desc = $isAssoc && $this->scrubber->isSensitiveKey($key)
                        ? '[REDACTED]'
                        : $this->describeValue($v, $depth + 1);
                    $preview[] = $isAssoc ? $this->scrubber->scrubString($key) . ': ' . $desc : $desc;
                    $shown++;
                }
                $suffix = $count > 3 ? ', ... +' . ( $count - 3 ) . ' more' : '';

                return 'array(' . $count . ') [' . implode(', ', $preview) . $suffix . ']';
            }

            return 'array(' . $count . ')';
        }
        if (is_object($value)) {
            $class = get_class($value);
            if ($value instanceof \Closure) {
                return $this->describeClosureDetailed($value);
            }
            if ($value instanceof \Throwable) {
                return (
                    $class
                    . '("'
                    . $this->scrubber->scrubString(mb_strimwidth($value->getMessage(), 0, 80, '...'))
                    . '")'
                );
            }
            if (method_exists($value, '__toString')) {
                $str = $this->scrubber->scrubString(mb_strimwidth((string) $value, 0, 80, '...'));

                return $class . ' "' . $str . '"';
            }

            return $class;
        }
        if (is_resource($value)) {
            return 'resource(' . get_resource_type($value) . ')';
        }

        return gettype($value);
    }

    public function describeClosureDetailed(\Closure $closure): string
    {
        try {
            $ref = new \ReflectionFunction($closure);
            $file = $ref->getFileName();
            $line = $ref->getStartLine();
            $filePart = $file !== false ? CrashPaths::relativePath($file) . ':' . $line : 'unknown';

            $params = [];
            foreach ($ref->getParameters() as $param) {
                $type = $param->getType();
                $paramStr = $type !== null ? (string) $type . ' $' . $param->getName() : '$' . $param->getName();
                $params[] = $paramStr;
            }

            $paramList = implode(', ', $params);
            $returnType = $ref->getReturnType();
            $returnStr = $returnType !== null ? ': ' . (string) $returnType : '';

            $bindClass = '';
            $scope = $ref->getClosureScopeClass();
            if ($scope !== null) {
                $bindClass = ' bound to ' . $scope->getName();
            }

            return 'Closure(' . $paramList . ')' . $returnStr . ' at ' . $filePart . $bindClass;
        } catch (\Throwable) {
            return 'Closure';
        }
    }

    public function buildPreviousChain(\Throwable $e, int $depth = 0): array
    {
        $chain = [];
        $prev = $e->getPrevious();
        $maxDepth = 3;

        while ($prev !== null && $depth < $maxDepth) {
            $entry = [
                'exception_class' => get_class($prev),
                'message' => $this->scrubber->scrubString($prev->getMessage()),
                'code' => $prev->getCode(),
                'file' => CrashPaths::relativePath($prev->getFile()),
                'line' => $prev->getLine(),
                'trace' => $this->buildTrace($prev),
            ];

            $snippet = $this->extractCodeSnippet($prev->getFile(), $prev->getLine());
            if ($snippet !== null) {
                $entry['code_snippet'] = $snippet;
            }

            $chain[] = $entry;
            $prev = $prev->getPrevious();
            $depth++;
        }

        return $chain;
    }

    public function extractCodeSnippet(string $file, int $line, int $contextLines = 3): ?array
    {
        if ($file === '' || $line <= 0 || !is_file($file) || !is_readable($file)) {
            return null;
        }

        try {
            $lines = @file($file, FILE_IGNORE_NEW_LINES);
            if ($lines === false) {
                return null;
            }

            $start = max(0, $line - $contextLines - 1);
            $end = min(count($lines) - 1, $line + $contextLines - 1);

            $snippet = [];
            for ($i = $start; $i <= $end; $i++) {
                $snippet[] = [
                    'line' => $i + 1,
                    'code' => $this->scrubber->scrubString($lines[$i]),
                    'highlight' => ( $i + 1 ) === $line,
                ];
            }

            return [
                'file' => CrashPaths::relativePath($file),
                'error_line' => $line,
                'lines' => $snippet,
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
