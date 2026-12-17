<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * 4.0.14: a search for positions must stop – OpenStreetMap Nominatim refused the request (403, 429), could not be reached,
 * or geocoding is switched off for every Kaleta site (Core\Geocoder::isOff). A DomainException, so an MCP tool that meets
 * it returns its English message as the error; the administration shows it in its own language (t()). Never retried in a loop.
 */
final class GeocoderRefused extends \DomainException
{
}
