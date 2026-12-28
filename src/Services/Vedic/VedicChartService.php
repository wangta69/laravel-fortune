<?php

namespace Pondol\Fortune\Services\Vedic;

class VedicChartService
{
    public const RASHIS = [
        0 => ['ko' => '양자리', 'sa' => '메샤 (Mesha)', 'en' => 'Aries', 'lord' => 'mars', 'element' => '불'],
        1 => ['ko' => '황소자리', 'sa' => '브리샤바 (Vrishabha)', 'en' => 'Taurus', 'lord' => 'venus', 'element' => '흙'],
        2 => ['ko' => '쌍둥이자리', 'sa' => '미투나 (Mithuna)', 'en' => 'Gemini', 'lord' => 'mercury', 'element' => '바람'],
        3 => ['ko' => '게자리', 'sa' => '카르카 (Karka)', 'en' => 'Cancer', 'lord' => 'moon', 'element' => '물'],
        4 => ['ko' => '사자자리', 'sa' => '심하 (Simha)', 'en' => 'Leo', 'lord' => 'sun', 'element' => '불'],
        5 => ['ko' => '처녀자리', 'sa' => '칸야 (Kanya)', 'en' => 'Virgo', 'lord' => 'mercury', 'element' => '흙'],
        6 => ['ko' => '천칭자리', 'sa' => '툴라 (Tula)', 'en' => 'Libra', 'lord' => 'venus', 'element' => '바람'],
        7 => ['ko' => '전갈자리', 'sa' => '브리쉬치카 (Vrishchika)', 'en' => 'Scorpio', 'lord' => 'mars', 'element' => '물'],
        8 => ['ko' => '사수자리', 'sa' => '다누 (Dhanu)', 'en' => 'Sagittarius', 'lord' => 'jupiter', 'element' => '불'],
        9 => ['ko' => '염소자리', 'sa' => '마카라 (Makara)', 'en' => 'Capricorn', 'lord' => 'saturn', 'element' => '흙'],
        10 => ['ko' => '물병자리', 'sa' => '쿰바 (Kumbha)', 'en' => 'Aquarius', 'lord' => 'saturn', 'element' => '바람'],
        11 => ['ko' => '물고기자리', 'sa' => '미나 (Meena)', 'en' => 'Pisces', 'lord' => 'jupiter', 'element' => '물'],
    ];

    public const PLANET_META = [
        'sun' => ['ko' => '태양', 'sa' => '수리야', 'abbr' => 'Su', 'color' => '#fbbf24'],
        'moon' => ['ko' => '달', 'sa' => '찬드라', 'abbr' => 'Mo', 'color' => '#e2e8f0'],
        'mars' => ['ko' => '화성', 'sa' => '망갈라', 'abbr' => 'Ma', 'color' => '#f87171'],
        'mercury' => ['ko' => '수성', 'sa' => '부다', 'abbr' => 'Me', 'color' => '#4ade80'],
        'jupiter' => ['ko' => '목성', 'sa' => '구루', 'abbr' => 'Ju', 'color' => '#facc15'],
        'venus' => ['ko' => '금성', 'sa' => '슈크라', 'abbr' => 'Ve', 'color' => '#f472b6'],
        'saturn' => ['ko' => '토성', 'sa' => '샤니', 'abbr' => 'Sa', 'color' => '#94a3b8'],
        'rahu' => ['ko' => '라후', 'sa' => '북교점', 'abbr' => 'Ra', 'color' => '#a78bfa'],
        'ketu' => ['ko' => '케투', 'sa' => '남교점', 'abbr' => 'Ke', 'abbr_ko' => '케투', 'color' => '#fb923c'],
    ];

    public const NAKSHATRAS = [
        ['index' => 1, 'slug' => 'ashwini', 'ko' => '아슈위니', 'en' => 'Ashwini', 'lord' => 'ketu', 'yoni' => '말 (수)'],
        ['index' => 2, 'slug' => 'bharani', 'ko' => '바라니', 'en' => 'Bharani', 'lord' => 'venus', 'yoni' => '코끼리 (수)'],
        ['index' => 3, 'slug' => 'krittika', 'ko' => '크리티카', 'en' => 'Krittika', 'lord' => 'sun', 'yoni' => '양 (암)'],
        ['index' => 4, 'slug' => 'rohini', 'ko' => '로히니', 'en' => 'Rohini', 'lord' => 'moon', 'yoni' => '뱀 (수)'],
        ['index' => 5, 'slug' => 'mrigashira', 'ko' => '므리가시라', 'en' => 'Mrigashira', 'lord' => 'mars', 'yoni' => '뱀 (암)'],
        ['index' => 6, 'slug' => 'ardra', 'ko' => '아르드라', 'en' => 'Ardra', 'lord' => 'rahu', 'yoni' => '개 (암)'],
        ['index' => 7, 'slug' => 'punarvasu', 'ko' => '푸나르바수', 'en' => 'Punarvasu', 'lord' => 'jupiter', 'yoni' => '고양이 (암)'],
        ['index' => 8, 'slug' => 'pushya', 'ko' => '푸샤', 'en' => 'Pushya', 'lord' => 'saturn', 'yoni' => '양 (수)'],
        ['index' => 9, 'slug' => 'ashlesha', 'ko' => '아슐레샤', 'en' => 'Ashlesha', 'lord' => 'mercury', 'yoni' => '고양이 (수)'],
        ['index' => 10, 'slug' => 'magha', 'ko' => '마가', 'en' => 'Magha', 'lord' => 'ketu', 'yoni' => '쥐 (수)'],
        ['index' => 11, 'slug' => 'purva-phalguni', 'ko' => '푸르바 팔구니', 'en' => 'Purva Phalguni', 'lord' => 'venus', 'yoni' => '쥐 (암)'],
        ['index' => 12, 'slug' => 'uttara-phalguni', 'ko' => '우타라 팔구니', 'en' => 'Uttara Phalguni', 'lord' => 'sun', 'yoni' => '소 (수)'],
        ['index' => 13, 'slug' => 'hasta', 'ko' => '하스타', 'en' => 'Hasta', 'lord' => 'moon', 'yoni' => '물소 (암)'],
        ['index' => 14, 'slug' => 'chitra', 'ko' => '치트라', 'en' => 'Chitra', 'lord' => 'mars', 'yoni' => '호랑이 (암)'],
        ['index' => 15, 'slug' => 'swati', 'ko' => '스와티', 'en' => 'Swati', 'lord' => 'rahu', 'yoni' => '물소 (수)'],
        ['index' => 16, 'slug' => 'vishakha', 'ko' => '비샤카', 'en' => 'Vishakha', 'lord' => 'jupiter', 'yoni' => '호랑이 (수)'],
        ['index' => 17, 'slug' => 'anuradha', 'ko' => '아누라다', 'en' => 'Anuradha', 'lord' => 'saturn', 'yoni' => '사슴 (암)'],
        ['index' => 18, 'slug' => 'jyeshtha', 'ko' => '제슈타', 'en' => 'Jyeshtha', 'lord' => 'mercury', 'yoni' => '사슴 (수)'],
        ['index' => 19, 'slug' => 'mula', 'ko' => '물라', 'en' => 'Mula', 'lord' => 'ketu', 'yoni' => '개 (수)'],
        ['index' => 20, 'slug' => 'purva-ashadha', 'ko' => '푸르바 아샤다', 'en' => 'Purva Ashadha', 'lord' => 'venus', 'yoni' => '원숭이 (수)'],
        ['index' => 21, 'slug' => 'uttara-ashadha', 'ko' => '우타라 아샤다', 'en' => 'Uttara Ashadha', 'lord' => 'sun', 'yoni' => '몽구스 (수)'],
        ['index' => 22, 'slug' => 'shravana', 'ko' => '슈라바나', 'en' => 'Shravana', 'lord' => 'moon', 'yoni' => '원숭이 (암)'],
        ['index' => 23, 'slug' => 'dhanishta', 'ko' => '다니쉬타', 'en' => 'Dhanishta', 'lord' => 'mars', 'yoni' => '사자 (암)'],
        ['index' => 24, 'slug' => 'shatabhisha', 'ko' => '샤타비샤', 'en' => 'Shatabhisha', 'lord' => 'rahu', 'yoni' => '말 (암)'],
        ['index' => 25, 'slug' => 'purva-bhadrapada', 'ko' => '푸르바 바드라파다', 'en' => 'Purva Bhadrapada', 'lord' => 'jupiter', 'yoni' => '사자 (수)'],
        ['index' => 26, 'slug' => 'uttara-bhadrapada', 'ko' => '우타라 바드라파다', 'en' => 'Uttara Bhadrapada', 'lord' => 'saturn', 'yoni' => '소 (암)'],
        ['index' => 27, 'slug' => 'revati', 'ko' => '레바티', 'en' => 'Revati', 'lord' => 'mercury', 'yoni' => '코끼리 (암)'],
    ];

    public function __construct(
        protected AstronomyCalculator $astro
    ) {}

    /**
     * 전체 출생 차트(D1, D9, D10, 낙샤트라, 요니, 하우스) 빌드
     */
    public function buildChart(
        string $birthDate,
        ?string $birthTime = null,
        float $lat = 37.5665,
        float $lon = 126.9780
    ): array {
        $hasTime = ! empty($birthTime);
        $timeStr = $hasTime ? $birthTime : '12:00';
        $raw = $this->astro->calculate("{$birthDate} {$timeStr}", $lat, $lon);

        $planets = [];
        foreach ($raw['planets'] as $key => $p) {
            $sidLon = $p['sidereal_lon'];
            $d1Sign = (int) floor($sidLon / 30.0) % 12;
            $degInSign = fmod($sidLon, 30.0);
            $d9Sign = $this->calcNavamsaSign($sidLon);
            $d10Sign = $this->calcDasamsaSign($sidLon);
            $nak = $this->resolveNakshatra($sidLon);

            $planets[$key] = array_merge($p, [
                'meta' => self::PLANET_META[$key],
                'd1_sign' => $d1Sign,
                'd1_rashi' => self::RASHIS[$d1Sign],
                'deg_in_sign' => round($degInSign, 2),
                'deg_dms' => $this->astro->toDms($degInSign),
                'd9_sign' => $d9Sign,
                'd9_rashi' => self::RASHIS[$d9Sign],
                'd10_sign' => $d10Sign,
                'd10_rashi' => self::RASHIS[$d10Sign],
                'nakshatra' => $nak,
                'tropical_sign' => self::RASHIS[(int) floor($p['tropical_lon'] / 30.0) % 12],
            ]);
        }

        // 출생시간 모름이면 달 별자리(찬드라 라그나)를 1하우스로 폴백
        $lagnaLon = $hasTime ? $raw['ascendant']['sidereal_lon'] : $planets['moon']['sidereal_lon'];
        $lagnaSign = (int) floor($lagnaLon / 30.0) % 12;
        $lagnaDegInSign = fmod($lagnaLon, 30.0);
        $d9LagnaSign = $this->calcNavamsaSign($lagnaLon);

        foreach ($planets as $key => &$p) {
            $p['house'] = (($p['d1_sign'] - $lagnaSign + 12) % 12) + 1;
            $p['d9_house'] = (($p['d9_sign'] - $d9LagnaSign + 12) % 12) + 1;
        }
        unset($p);

        return [
            'meta' => [
                'utc' => $raw['utc_datetime'],
                'ayanamsa' => $raw['ayanamsa'],
                'ayanamsa_dms' => $raw['ayanamsa_dms'],
                'has_birth_time' => $hasTime,
                'basis_label' => $hasTime ? '라그나 (상승궁 기준)' : '찬드라 라그나 (시간 미상 · 달 기준)',
            ],
            'lagna' => [
                'sidereal_lon' => round($lagnaLon, 4),
                'deg_dms' => $this->astro->toDms($lagnaDegInSign),
                'sign' => $lagnaSign,
                'rashi' => self::RASHIS[$lagnaSign],
                'nakshatra' => $this->resolveNakshatra($lagnaLon),
                'd9_sign' => $d9LagnaSign,
                'd9_rashi' => self::RASHIS[$d9LagnaSign],
            ],
            'planets' => $planets,
            'd1_houses' => $this->buildNorthIndianHouses($lagnaSign, $planets, 'd1'),
            'd9_houses' => $this->buildNorthIndianHouses($d9LagnaSign, $planets, 'd9'),
        ];
    }

    /**
     * 27 낙샤트라 & 4 파다 계산 (각 13°20' = 800분, 1파다 = 3°20' = 200분)
     */
    public function resolveNakshatra(float $siderealLon): array
    {
        $totalMinutes = $siderealLon * 60.0;
        $nakIdx = min(26, (int) floor($totalMinutes / 800.0));
        $remMinutes = $totalMinutes - ($nakIdx * 800.0);
        $pada = min(4, (int) floor($remMinutes / 200.0) + 1);

        $info = self::NAKSHATRAS[$nakIdx];

        return array_merge($info, ['pada' => $pada]);
    }

    /**
     * D9 (나밤사 - 결혼/영혼 차트) 별자리 계산 (BPHS 정식)
     */
    private function calcNavamsaSign(float $siderealLon): int
    {
        $sign = (int) floor($siderealLon / 30.0) % 12;
        $degInSign = fmod($siderealLon, 30.0);
        $part = min(8, (int) floor($degInSign / (30.0 / 9.0)));

        $startOffset = match ($sign % 4) {
            0 => 0, // 불(양·사자·사수) -> 양자리(0)부터
            1 => 9, // 흙(황소·처녀·염소) -> 염소자리(9)부터
            2 => 6, // 바람(쌍둥이·천칭·물병) -> 천칭자리(6)부터
            3 => 3, // 물(게·전갈·물고기) -> 게자리(3)부터
        };

        return ($startOffset + $part) % 12;
    }

    /**
     * D10 (다삼사 - 직업/성공 차트) 별자리 계산 (BPHS 정식)
     */
    private function calcDasamsaSign(float $siderealLon): int
    {
        $sign = (int) floor($siderealLon / 30.0) % 12;
        $degInSign = fmod($siderealLon, 30.0);
        $part = min(9, (int) floor($degInSign / 3.0));

        // 홀수 별자리(0,2,4...)는 본인부터, 짝수 별자리(1,3,5...)는 9번째 별자리부터
        $startSign = ($sign % 2 === 0) ? $sign : ($sign + 8) % 12;

        return ($startSign + $part) % 12;
    }

    /**
     * 북인도식 SVG 12하우스 매핑 데이터 생성
     */
    private function buildNorthIndianHouses(int $lagnaSign, array $planets, string $mode): array
    {
        $houses = [];
        $signKey = $mode === 'd9' ? 'd9_sign' : 'd1_sign';
        $houseKey = $mode === 'd9' ? 'd9_house' : 'house';

        for ($h = 1; $h <= 12; $h++) {
            $signIdx = ($lagnaSign + $h - 1) % 12;
            $houses[$h] = [
                'house' => $h,
                'sign_num' => $signIdx + 1, // 북인도식 차트 숫자 (1=양자리 ~ 12=물고기자리)
                'rashi' => self::RASHIS[$signIdx],
                'planets' => [],
            ];
        }

        foreach ($planets as $p) {
            $hNum = $p[$houseKey];
            $houses[$hNum]['planets'][] = [
                'abbr' => $p['meta']['abbr'].($p['is_retrograde'] && ! in_array($p['key'], ['sun', 'moon', 'rahu', 'ketu']) ? '(R)' : ''),
                'ko' => $p['meta']['ko'],
                'color' => $p['meta']['color'],
            ];
        }

        return $houses;
    }
}
