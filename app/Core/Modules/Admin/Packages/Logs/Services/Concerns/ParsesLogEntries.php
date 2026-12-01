<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Services\Concerns;

/**
 * Parses and sanitises raw log content into structured entries; relies on extractFileInfo() and getRelativePath() from the host.
 */
trait ParsesLogEntries
{
    protected function parseLogContent(string $content): array
    {
        if (empty($content)) {
            return [];
        }

        $pattern = '/\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] ([\w.-]+)\.([A-Za-z]+): (.*?)(?=\n\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]|$)/s';
        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);

        $entries = [];
        foreach ($matches as $match) {
            if (count($match) < 5) {
                continue;
            }

            $datetime = $match[1] ?? '';
            $channel = $match[2] ?? 'unknown';
            $level = strtolower($match[3] ?? 'info');
            $message = $match[4] ?? '';

            $messageParts = $this->parseMessageAndContext($message);

            $cleanMessage = $this->sanitizeMessage($messageParts['message']);

            $fileInfo = $this->extractFileInfo($message);

            if (empty($fileInfo['file_path']) && !empty($messageParts['context'])) {
                $decodedContext = json_decode($messageParts['context'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedContext)) {
                    $ctxFile = $decodedContext['file'] ?? '';
                    $ctxLine = (int) ( $decodedContext['line'] ?? 0 );
                    if ($ctxFile && $ctxLine) {
                        $fileInfo = [
                            'file_path' => $ctxFile,
                            'line_number' => $ctxLine,
                            'file_name' => basename($ctxFile),
                            'relative_path' => $this->getRelativePath($ctxFile),
                        ];
                    }
                }
            }

            $entries[] = [
                'datetime' => $datetime,
                'channel' => $channel,
                'level' => $level,
                'message' => $cleanMessage,
                'context' => $messageParts['context'],
                'full_message' => trim($message),
                'severity' => $this->getLevelSeverity($level),
                'file_info' => $fileInfo,
                'code_context' => [],
            ];
        }

        return $entries;
    }

    protected function parseMessageAndContext(string $message): array
    {
        $contextStart = strrpos($message, ' {');

        if ($contextStart !== false) {
            $messageText = trim(substr($message, 0, $contextStart));
            $contextJson = trim(substr($message, $contextStart));

            $context = json_decode($contextJson, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return [
                    'message' => $messageText,
                    'context' => $contextJson,
                ];
            }
        }

        return [
            'message' => trim($message),
            'context' => '',
        ];
    }

    protected function sanitizeMessage(string $message): string
    {
        $message = preg_replace('/(\?|&)accessKey=([^&\s]+)/i', '$1accessKey=***', $message);
        $message = preg_replace('/password["\']?\s*[:=]\s*["\']?([^"\'\s,}]+)/i', 'password="***"', $message);
        $message = preg_replace('/token["\']?\s*[:=]\s*["\']?([^"\'\s,}]+)/i', 'token="***"', $message);

        $message = str_replace("\n", '<br>', $message);

        return $message;
    }

    protected function getLevelSeverity(string $level): int
    {
        $severityMap = [
            'emergency' => 8,
            'alert' => 7,
            'critical' => 6,
            'error' => 5,
            'warning' => 4,
            'notice' => 3,
            'info' => 2,
            'debug' => 1,
        ];

        return $severityMap[$level] ?? 2;
    }
}
