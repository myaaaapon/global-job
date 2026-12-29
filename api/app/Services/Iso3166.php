<?php

namespace App\Services;

/**
 * 取得元が名前で返す国と地域を、ISO 3166 のコードに変換する対応表。
 * 表にない名前は null になり、呼び出し側は元の表記を残す。地域の表は米国、日本、カナダだけを持つ。
 */
class Iso3166
{
    private const COUNTRIES = [
        'argentina' => 'AR', 'australia' => 'AU', 'austria' => 'AT', 'bahrain' => 'BH', 'belgium' => 'BE',
        'brazil' => 'BR', 'canada' => 'CA', 'chile' => 'CL', 'china' => 'CN', 'colombia' => 'CO',
        'czech republic' => 'CZ', 'czechia' => 'CZ', 'denmark' => 'DK', 'djibouti' => 'DJ', 'egypt' => 'EG',
        'finland' => 'FI', 'france' => 'FR', 'germany' => 'DE', 'greece' => 'GR', 'hong kong' => 'HK',
        'iceland' => 'IS', 'india' => 'IN', 'indonesia' => 'ID', 'ireland' => 'IE', 'israel' => 'IL',
        'italy' => 'IT', 'japan' => 'JP', 'jordan' => 'JO', 'kenya' => 'KE', 'korea' => 'KR',
        'south korea' => 'KR', 'kuwait' => 'KW', 'malaysia' => 'MY', 'mexico' => 'MX', 'netherlands' => 'NL',
        'new zealand' => 'NZ', 'norway' => 'NO', 'philippines' => 'PH', 'poland' => 'PL', 'portugal' => 'PT',
        'qatar' => 'QA', 'romania' => 'RO', 'saudi arabia' => 'SA', 'singapore' => 'SG', 'south africa' => 'ZA',
        'spain' => 'ES', 'sweden' => 'SE', 'switzerland' => 'CH', 'taiwan' => 'TW', 'thailand' => 'TH',
        'turkey' => 'TR', 'united arab emirates' => 'AE', 'united kingdom' => 'GB', 'united states' => 'US',
        'vietnam' => 'VN',
    ];

    private const SUBDIVISIONS = [
        'US' => [
            'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR', 'california' => 'CA',
            'colorado' => 'CO', 'connecticut' => 'CT', 'delaware' => 'DE', 'district of columbia' => 'DC',
            'florida' => 'FL', 'georgia' => 'GA', 'hawaii' => 'HI', 'idaho' => 'ID', 'illinois' => 'IL',
            'indiana' => 'IN', 'iowa' => 'IA', 'kansas' => 'KS', 'kentucky' => 'KY', 'louisiana' => 'LA',
            'maine' => 'ME', 'maryland' => 'MD', 'massachusetts' => 'MA', 'michigan' => 'MI', 'minnesota' => 'MN',
            'mississippi' => 'MS', 'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE', 'nevada' => 'NV',
            'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM', 'new york' => 'NY',
            'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH', 'oklahoma' => 'OK', 'oregon' => 'OR',
            'pennsylvania' => 'PA', 'rhode island' => 'RI', 'south carolina' => 'SC', 'south dakota' => 'SD',
            'tennessee' => 'TN', 'texas' => 'TX', 'utah' => 'UT', 'vermont' => 'VT', 'virginia' => 'VA',
            'washington' => 'WA', 'west virginia' => 'WV', 'wisconsin' => 'WI', 'wyoming' => 'WY',
            'american samoa' => 'AS', 'guam' => 'GU', 'northern mariana islands' => 'MP', 'puerto rico' => 'PR',
            'virgin islands' => 'VI',
        ],
        'JP' => [
            'hokkaido' => '01', 'aomori' => '02', 'iwate' => '03', 'miyagi' => '04', 'akita' => '05',
            'yamagata' => '06', 'fukushima' => '07', 'ibaraki' => '08', 'tochigi' => '09', 'gunma' => '10',
            'saitama' => '11', 'chiba' => '12', 'tokyo' => '13', 'kanagawa' => '14', 'niigata' => '15',
            'toyama' => '16', 'ishikawa' => '17', 'fukui' => '18', 'yamanashi' => '19', 'nagano' => '20',
            'gifu' => '21', 'shizuoka' => '22', 'aichi' => '23', 'mie' => '24', 'shiga' => '25', 'kyoto' => '26',
            'osaka' => '27', 'hyogo' => '28', 'nara' => '29', 'wakayama' => '30', 'tottori' => '31',
            'shimane' => '32', 'okayama' => '33', 'hiroshima' => '34', 'yamaguchi' => '35', 'tokushima' => '36',
            'kagawa' => '37', 'ehime' => '38', 'kochi' => '39', 'fukuoka' => '40', 'saga' => '41',
            'nagasaki' => '42', 'kumamoto' => '43', 'oita' => '44', 'miyazaki' => '45', 'kagoshima' => '46',
            'okinawa' => '47',
        ],
        'CA' => [
            'alberta' => 'AB', 'british columbia' => 'BC', 'manitoba' => 'MB', 'new brunswick' => 'NB',
            'newfoundland and labrador' => 'NL', 'northwest territories' => 'NT', 'nova scotia' => 'NS',
            'nunavut' => 'NU', 'ontario' => 'ON', 'prince edward island' => 'PE', 'quebec' => 'QC',
            'saskatchewan' => 'SK', 'yukon' => 'YT',
        ],
    ];

    /**
     * @param string $name 英語の国名
     * @return string|null alpha-2
     */
    public static function countryCode(string $name): ?string
    {
        return self::COUNTRIES[strtolower(trim($name))] ?? null;
    }

    /**
     * @param string $countryCode alpha-2
     * @param string $name 英語の地域名
     * @return string|null ISO 3166-2
     */
    public static function subdivisionCode(string $countryCode, string $name): ?string
    {
        $code = self::SUBDIVISIONS[$countryCode][strtolower(trim($name))] ?? null;

        return $code === null ? null : "{$countryCode}-{$code}";
    }
}
