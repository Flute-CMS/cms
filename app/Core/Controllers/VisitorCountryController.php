<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The visitor's country from the edge's geo header (Cloudflare, CloudFront, nginx/Apache GeoIP).
 * No GeoIP database here: without such a header the answer is null. A forged header only steers the visitor's own address.
 */
final class VisitorCountryController extends BaseController
{
    private const HEADERS = ['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-Country-Code', 'X-Geo-Country'];

    private const SERVER_VARS = ['GEOIP_COUNTRY_CODE', 'GEOIP2_COUNTRY_CODE', 'MM_COUNTRY_CODE'];

    #[Route(uri: '/visitor/country', methods: ['GET'], name: 'visitor.country')]
    public function __invoke(FluteRequest $request): JsonResponse
    {
        $response = new JsonResponse(['country' => self::country($request)]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public static function country(FluteRequest $request): ?string
    {
        $values = array_merge(
            array_map(static fn(string $h): mixed => $request->headers->get($h), self::HEADERS),
            array_map(static fn(string $v): mixed => $request->server->get($v), self::SERVER_VARS),
        );
        foreach ($values as $value) {
            $code = is_string($value) ? strtoupper(trim($value)) : '';
            // XX / T1 are Cloudflare's "unknown" and "Tor"
            if (preg_match('/^[A-Z]{2}$/', $code) === 1 && $code !== 'XX') {
                return $code;
            }
        }

        return null;
    }
}
