<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Http\CspNonce;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

final class CspReportController extends BaseController
{
    private const FIELDS = [
        'document-uri',
        'blocked-uri',
        'violated-directive',
        'source-file',
        'line-number',
        'script-sample',
    ];

    #[Post(
        CspNonce::REPORT_PATH,
        name: 'csp.report',
        middleware: 'throttle:ip,30,60',
        withoutMiddleware: ['csrf', 'maintenance'],
    )]
    public function __invoke(FluteRequest $request): Response
    {
        $report = json_decode(substr((string) $request->getContent(), 0, 16384), true);
        $report = is_array($report) && is_array($report['csp-report'] ?? null) ? $report['csp-report'] : [];

        $fields = [];
        foreach (self::FIELDS as $field) {
            $value = $report[$field] ?? null;
            if (is_scalar($value)) {
                $fields[$field] = mb_substr((string) $value, 0, 300);
            }
        }

        if ($fields !== []) {
            logs('security')->warning('csp: ' . ( CspNonce::enforced() ? 'blocked' : 'would block' ), $fields);
        }

        return new Response('', 204);
    }
}
