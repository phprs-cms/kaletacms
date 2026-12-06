<?php

declare(strict_types=1);

namespace Kaleta\Front;

use Kaleta\Core\Settings;

/**
 * Company details from "Nastavení → Firma" (Business details): address, company ID, phone, opening hours, map. Used by
 * the Company details element (site) and by schema.org structured data (Organization / LocalBusiness) for search engines
 * and AI assistants.
 *
 * Opening hours are entered in human form, line by line („Po–Pá 8:00–17:00“, „So 9–12“, „Ne zavřeno“); the site prints
 * them as written, for structured data they are parsed.
 */
final class Company
{
    /** schema.org business types (key => label in Settings). */
    public const array TYPES = [
        'Organization' => 'company without premises for customers',
        'LocalBusiness' => 'business premises (general)',
        'HomeAndConstructionBusiness' => 'crafts and construction',
        'ProfessionalService' => 'professional services (consulting, agency)',
        'LegalService' => 'legal services',
        'AccountingService' => 'accounting and tax',
        'MedicalBusiness' => 'health and care',
        'AutomotiveBusiness' => 'car service and cars',
        'Store' => 'obchod',
        'FoodEstablishment' => 'restaurant, café',
        'LodgingBusiness' => 'ubytování',
        'SportsActivityLocation' => 'sport and fitness',
        'EducationalOrganization' => 'school and courses',
    ];

    /** Address in lines (street; postcode and city; country, only when it is not Czech) – Core\SenderIdentity since 3.51. @return list<string> */
    public static function address(Settings $s): array
    {
        return \Kaleta\Core\SenderIdentity::address($s);
    }

    /** @return list<string> opening hours lines as the administrator entered them */
    public static function openingHoursLines(Settings $s): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $s->get('company_hours')) ?: []), fn (string $r): bool => $r !== ''));
    }

    /**
     * Company for schema.org (publisher of the site as well as a separate node on the home page).
     *
     * @param callable(string): string $absoluteUrl converts an image URL to an absolute one
     * @return array<string, mixed>
     */
    public static function schema(Settings $s, string $siteSettings, callable $absoluteUrl): array
    {
        $type = isset(self::TYPES[$s->get('company_type')]) ? $s->get('company_type') : 'Organization';
        $url = array_filter(['@type' => 'PostalAddress', 'streetAddress' => $s->get('company_street'), 'addressLocality' => $s->get('company_city'),
            'postalCode' => $s->get('company_postcode'), 'addressCountry' => $s->get('company_country')]);
        [$lat, $lng] = array_map('trim', explode(',', $s->get('company_gps'), 2)) + [1 => ''];

        return array_filter([
            '@type' => $type,
            '@id' => $siteSettings . '#firma',
            'name' => $s->get('site_name'),
            'legalName' => $s->get('company_name'),
            'url' => $siteSettings,
            'logo' => $s->get('logo') !== '' ? $absoluteUrl($s->get('logo')) : null,
            'image' => $s->get('logo') !== '' && $type !== 'Organization' ? $absoluteUrl($s->get('logo')) : null,
            'description' => $s->get('site_description'),
            'email' => $s->get('company_email'),
            'telephone' => $s->get('company_phone'),
            'vatID' => $s->get('company_vat_id'),
            'identifier' => $s->get('company_id') !== '' ? ['@type' => 'PropertyValue', 'propertyID' => $s->get('company_country') === 'CZ' ? 'Company ID' : 'Company ID', 'value' => $s->get('company_id')] : null,
            'address' => count($url) > 1 ? $url : null,
            'geo' => is_numeric($lat) && is_numeric($lng) ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $lat, 'longitude' => (float) $lng] : null,
            'hasMap' => $s->get('company_map'),
            'openingHoursSpecification' => $type !== 'Organization' ? (\Kaleta\Core\Hours::specification($s->get('company_hours'), \Kaleta\Core\Language::defaults($s)) ?: null) : null,
            'sameAs' => array_values(array_filter(array_map($s->get(...), ['social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_linkedin']))) ?: null,
        ], fn (mixed $v): bool => $v !== null && $v !== '');
    }
}
