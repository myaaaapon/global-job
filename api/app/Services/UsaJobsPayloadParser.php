<?php

namespace App\Services;

use App\Enums\ContractType;
use App\Enums\RemoteType;

/**
 * USAJOBS Search API の応答の1件分 (SearchResultItems の要素) から、決まった変換で得られる値を取り出す。
 * 応答の形は取得元ごとに違うため、取得元を増やすときは、同じキーを返すクラスを足す。
 * 文字列は取得元の値のままで、表示できる形に整えるのは呼び出し側である。
 *
 * @phpstan-type Salary array{salary_min: float|null, salary_max: float|null, salary_currency: string|null, salary_interval: string|null, raw_salary: string|null}
 * @phpstan-type Location array{country_code: string|null, subdivision_code: string|null, city_name: string, latitude: float|null, longitude: float|null, raw_location: string}
 */
class UsaJobsPayloadParser
{
    /**
     * USAJOBS は米国政府の求人のため、雇用主の国は応答になく、固定する。勤務地の国とは異なる場合がある。
     */
    private const EMPLOYER_COUNTRY = ['code' => 'US', 'name' => 'アメリカ合衆国'];

    /**
     * 応答に通貨の項目はなく、米ドルで示される。
     */
    private const CURRENCY = 'USD';

    private const RATE_INTERVALS = ['PA' => 'year', 'PM' => 'month', 'PH' => 'hour'];

    private const CONTRACT_TYPES = [
        'Permanent' => ContractType::FullTime,
        'Term' => ContractType::FixedTerm,
        'Temporary' => ContractType::FixedTerm,
        'Internships' => ContractType::Internship,
    ];

    /**
     * 仕事内容にする UserArea.Details の項目
     */
    private const SECTIONS = ['JobSummary', 'MajorDuties', 'Requirements', 'Education', 'Evaluations', 'Benefits', 'HowToApply', 'OtherInformation'];

    /**
     * decimal(12, 2) の列に入る最大値
     */
    private const MAX_AMOUNT = 9999999999.99;

    /**
     * @param string $payload 取得した生の応答
     * @return array{title: string, description: string, company_name: string, company_country: array{code: string, name: string}, contract_type: ContractType, remote_type: RemoteType, published_on: string, salary: Salary, locations: list<Location>}|null 題名、仕事内容、会社名を読み取れない場合は null
     */
    public function parse(string $payload): ?array
    {
        $descriptor = json_decode($payload, true)['MatchedObjectDescriptor'] ?? null;
        if (!is_array($descriptor)) {
            return null;
        }

        $title = $this->string($descriptor['PositionTitle'] ?? null);
        $company = $this->string($descriptor['OrganizationName'] ?? null);
        $description = $this->description($descriptor);
        if ($title === '' || $company === '' || $description === '') {
            return null;
        }

        return [
            'title' => $title,
            'description' => $description,
            'company_name' => $company,
            'company_country' => self::EMPLOYER_COUNTRY,
            'contract_type' => self::CONTRACT_TYPES[$this->string($descriptor['PositionOfferingType'][0]['Name'] ?? null)] ?? ContractType::Other,
            'remote_type' => ($descriptor['UserArea']['Details']['RemoteIndicator'] ?? null) === true ? RemoteType::FullRemote : RemoteType::Other,
            'published_on' => substr($this->string($descriptor['PublicationStartDate'] ?? null), 0, 10),
            'salary' => $this->salary($descriptor['PositionRemuneration'] ?? null),
            'locations' => $this->locations($descriptor['PositionLocation'] ?? null),
        ];
    }

    /**
     * @param mixed $value
     * @return string 文字列や数値でない場合は空文字
     */
    private function string($value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    /**
     * @param array<mixed> $descriptor MatchedObjectDescriptor
     * @return string
     */
    private function description(array $descriptor): string
    {
        $values = [];
        foreach (self::SECTIONS as $key) {
            $values[] = $descriptor['UserArea']['Details'][$key] ?? null;
        }
        $values[] = $descriptor['QualificationSummary'] ?? null;

        $sections = array_map(function ($value) {
            return implode("\n", array_filter(array_map([$this, 'string'], (array) $value)));
        }, $values);

        return implode("\n\n", array_filter($sections));
    }

    /**
     * 数値にするのは最初の範囲だけで、すべての範囲は表記に残す。
     * 支払い間隔が分からない金額は比べられないため、数値にしない。
     *
     * @param mixed $remunerations PositionRemuneration
     * @return Salary salary_ で始まるカラムの値
     */
    private function salary($remunerations): array
    {
        $ranges = array_values(array_filter((array) $remunerations, 'is_array'));
        $interval = self::RATE_INTERVALS[$this->string($ranges[0]['RateIntervalCode'] ?? null)] ?? null;
        $min = $interval === null ? null : $this->amount($ranges[0]['MinimumRange'] ?? null);
        $max = $interval === null ? null : $this->amount($ranges[0]['MaximumRange'] ?? null);

        $text = implode(', ', array_map(function (array $range) {
            return trim(sprintf(
                '%s %s-%s %s',
                self::CURRENCY,
                $this->string($range['MinimumRange'] ?? null),
                $this->string($range['MaximumRange'] ?? null),
                $this->string($range['RateIntervalCode'] ?? null)
            ));
        }, $ranges));

        $converted = $min !== null || $max !== null;

        return [
            'salary_min' => $min,
            'salary_max' => $max,
            'salary_currency' => $converted ? self::CURRENCY : null,
            'salary_interval' => $converted ? $interval : null,
            'raw_salary' => $text === '' ? null : $text,
        ];
    }

    /**
     * @param mixed $value
     * @return float|null 列に入る範囲の数値でない場合は null
     */
    private function amount($value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;

        return $amount >= 0 && $amount <= self::MAX_AMOUNT ? $amount : null;
    }

    /**
     * CountryCode と CountrySubDivisionCode は、項目名と違いコードではなく英語の名前が入っている。
     * 座標は、緯度と経度がともに 0 の場合は未設定とみなす。
     *
     * @param mixed $values PositionLocation
     * @return list<Location> job_posting_locations のカラムの値の配列
     */
    private function locations($values): array
    {
        $locations = [];
        foreach (array_filter((array) $values, 'is_array') as $value) {
            $city = $this->string($value['CityName'] ?? null);
            $country = Iso3166::countryCode($this->string($value['CountryCode'] ?? null));
            $latitude = $value['Latitude'] ?? null;
            $longitude = $value['Longitude'] ?? null;
            $located = is_numeric($latitude) && is_numeric($longitude)
                && abs((float) $latitude) <= 90 && abs((float) $longitude) <= 180
                && ((float) $latitude !== 0.0 || (float) $longitude !== 0.0);

            $locations[] = [
                'country_code' => $country,
                'subdivision_code' => $country === null ? null : Iso3166::subdivisionCode($country, $this->string($value['CountrySubDivisionCode'] ?? null)),
                'city_name' => $city,
                'latitude' => $located ? (float) $latitude : null,
                'longitude' => $located ? (float) $longitude : null,
                'raw_location' => $this->string($value['LocationName'] ?? null) ?: $city,
            ];
        }

        return $locations;
    }
}
