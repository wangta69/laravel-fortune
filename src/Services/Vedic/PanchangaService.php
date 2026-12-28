<?php

namespace Pondol\Fortune\Services\Vedic;

use Carbon\Carbon;

class PanchangaService
{
    private const TITHIS = [
        '프라티파다 (시작)', '드위티야 (안정)', '트리티야 (힘)', '차투르티 (장애 돌파)', '판차미 (지혜·성취)',
        '샤쉬티 (명예)', '사프타미 (우호)', '아쉬타미 (대립 주의)', '나바미 (강직)', '다샤미 (성공)',
        '에카다시 (정화·절제)', '드와다시 (봉사·명예)', '트라요다시 (인연·승리)', '차투르다시 (주의·정리)',
    ];

    private const NITYA_YOGAS = [
        ['name' => '비쉬캄바 (Vishkambha)', 'nature' => '주의'],
        ['name' => '프리티 (Priti)', 'nature' => '대길'],
        ['name' => '아유쉬만 (Ayushman)', 'nature' => '길'],
        ['name' => '사우바갸 (Saubhagya)', 'nature' => '대길'],
        ['name' => '쇼바나 (Shobhana)', 'nature' => '길'],
        ['name' => '아티간다 (Atiganda)', 'nature' => '주의'],
        ['name' => '수카르마 (Sukarma)', 'nature' => '대길'],
        ['name' => '드리티 (Dhriti)', 'nature' => '길'],
        ['name' => '슐라 (Shula)', 'nature' => '주의'],
        ['name' => '간다 (Ganda)', 'nature' => '주의'],
        ['name' => '브리디 (Vriddhi)', 'nature' => '대길'],
        ['name' => '드루바 (Dhruva)', 'nature' => '길'],
        ['name' => '뱌가타 (Vyaghata)', 'nature' => '주의'],
        ['name' => '하르샤나 (Harshana)', 'nature' => '대길'],
        ['name' => '바즈라 (Vajra)', 'nature' => '주의'],
        ['name' => '싯디 (Siddhi)', 'nature' => '대길'],
        ['name' => '뱌티파타 (Vyatipata)', 'nature' => '흉'],
        ['name' => '바리얀 (Variyan)', 'nature' => '길'],
        ['name' => '파리가 (Parigha)', 'nature' => '주의'],
        ['name' => '시바 (Shiva)', 'nature' => '대길'],
        ['name' => '싯다 (Siddha)', 'nature' => '대길'],
        ['name' => '사드야 (Sadhya)', 'nature' => '길'],
        ['name' => '슈바 (Shubha)', 'nature' => '대길'],
        ['name' => '슈클라 (Shukla)', 'nature' => '길'],
        ['name' => '브라흐마 (Brahma)', 'nature' => '대길'],
        ['name' => '인드라 (Indra)', 'nature' => '길'],
        ['name' => '바이두리티 (Vaidhriti)', 'nature' => '흉'],
    ];

    private const MOVABLE_KARANAS = [
        '바바 (Bava)', '발라바 (Balava)', '카울라바 (Kaulava)', '타이틸라 (Taitila)',
        '가라 (Gara)', '바니자 (Vanija)', '비슈티/바드라 (Vishti · 주의)',
    ];

    private const VARA_INFO = [
        0 => ['ko' => '일요일 (라비바라)', 'lord' => 'sun', 'planet_ko' => '태양'],
        1 => ['ko' => '월요일 (소마바라)', 'lord' => 'moon', 'planet_ko' => '달'],
        2 => ['ko' => '화요일 (망갈라바라)', 'lord' => 'mars', 'planet_ko' => '화성'],
        3 => ['ko' => '수요일 (부다바라)', 'lord' => 'mercury', 'planet_ko' => '수성'],
        4 => ['ko' => '목요일 (구루바라)', 'lord' => 'jupiter', 'planet_ko' => '목성'],
        5 => ['ko' => '금요일 (슈크라바라)', 'lord' => 'venus', 'planet_ko' => '금성'],
        6 => ['ko' => '토요일 (샤니바라)', 'lord' => 'saturn', 'planet_ko' => '토성'],
    ];

    // 낮 8등분 중 요일별 라후칼람 슬롯 (1-based)
    private const RAHU_SLOT = [0 => 8, 1 => 2, 2 => 7, 3 => 5, 4 => 6, 5 => 4, 6 => 3];

    private const YAMA_SLOT = [0 => 5, 1 => 4, 2 => 3, 3 => 2, 4 => 1, 5 => 7, 6 => 6];

    private const GULIKA_SLOT = [0 => 7, 1 => 6, 2 => 5, 3 => 4, 4 => 3, 5 => 2, 6 => 1];

    public function __construct(
        protected AstronomyCalculator $astro,
        protected VedicChartService $chartService
    ) {}

    /**
     * 특정 날짜(기본 오늘)의 판창가 5대 요소 및 길흉시 계산
     */
    public function calculate(
        ?string $date = null,
        float $lat = 37.5665,
        float $lon = 126.9780,
        string $timezone = 'Asia/Seoul'
    ): array {
        $dt = $date ? Carbon::parse($date, $timezone) : Carbon::now($timezone);
        [$sunrise, $sunset] = $this->calculateSunTimes($dt, $lat, $lon);

        // 전통 판창가는 해당 일의 일출 시점을 기준으로 5대 요소를 판정합니다.
        $raw = $this->astro->calculate($sunrise->format('Y-m-d H:i'), $lat, $lon, $timezone);
        $sunLon = $raw['planets']['sun']['sidereal_lon'];
        $moonLon = $raw['planets']['moon']['sidereal_lon'];

        // 1. Vara (요일)
        $dow = $dt->dayOfWeek;
        $vara = self::VARA_INFO[$dow];

        // 2. Tithi (달-태양 각도차 / 12도)
        $diff = $this->astro->norm360($moonLon - $sunLon);
        $tithiIdx = (int) floor($diff / 12.0); // 0..29
        $paksha = $tithiIdx < 15 ? '슈클라 팍샤 (상현·증가)' : '크리슈나 팍샤 (하현·감소)';
        $tithiNum = ($tithiIdx % 15) + 1;
        if ($tithiIdx === 14) {
            $tithiName = '푸르니마 (보름달)';
        } elseif ($tithiIdx === 29) {
            $tithiName = '아마바샤 (그믐/신월)';
        } else {
            $tithiName = self::TITHIS[$tithiNum - 1];
        }

        // 3. Nakshatra (오늘 달의 별자리)
        $nakshatra = $this->chartService->resolveNakshatra($moonLon);

        // 4. Yoga ((태양+달) / 13°20')
        $sum = $this->astro->norm360($moonLon + $sunLon);
        $yogaIdx = min(26, (int) floor($sum / (360.0 / 27.0)));
        $yoga = self::NITYA_YOGAS[$yogaIdx];

        // 5. Karana (반티티 6도 간격, 0..59)
        $karanaSlot = (int) floor($diff / 6.0);
        if ($karanaSlot === 0) {
            $karana = '킴스투그나 (Kimstughna)';
        } elseif ($karanaSlot === 57) {
            $karana = '샤쿠니 (Shakuni · 주의)';
        } elseif ($karanaSlot === 58) {
            $karana = '차투쉬파다 (Chatushpada · 주의)';
        } elseif ($karanaSlot === 59) {
            $karana = '나가 (Naga · 주의)';
        } else {
            $karana = self::MOVABLE_KARANAS[($karanaSlot - 1) % 7];
        }

        // 6. 낮 시간대 8등분 길흉시 계산
        $daySeconds = $sunrise->diffInSeconds($sunset);
        $slotSeconds = (int) round($daySeconds / 8);

        $formatSlot = function (int $slot) use ($sunrise, $slotSeconds) {
            $s = $sunrise->copy()->addSeconds(($slot - 1) * $slotSeconds);
            $e = $sunrise->copy()->addSeconds($slot * $slotSeconds);

            return $s->format('H:i').' ~ '.$e->format('H:i');
        };

        // 아비지트 무후르타 (정오 기준 1/15일, 약 ±24분)
        $solarNoon = $sunrise->copy()->addSeconds((int) round($daySeconds / 2));
        $halfMuhurta = (int) round($daySeconds / 30);
        $abhijit = $solarNoon->copy()->subSeconds($halfMuhurta)->format('H:i')
            .' ~ '.$solarNoon->copy()->addSeconds($halfMuhurta)->format('H:i');

        return [
            'date' => $dt->format('Y-m-d'),
            'sunrise' => $sunrise->format('H:i'),
            'sunset' => $sunset->format('H:i'),
            'vara' => $vara,
            'paksha' => $paksha,
            'tithi' => ['number' => $tithiNum, 'name' => $tithiName],
            'nakshatra' => $nakshatra,
            'yoga' => $yoga,
            'karana' => $karana,
            'muhurta' => [
                'abhijit' => $abhijit,
                'rahu_kalam' => $formatSlot(self::RAHU_SLOT[$dow]),
                'yamaganda' => $formatSlot(self::YAMA_SLOT[$dow]),
                'gulika_kalam' => $formatSlot(self::GULIKA_SLOT[$dow]),
            ],
        ];
    }

    /**
     * PHP 내장 date_sun_info()를 활용한 정확한 일출/일몰 계산
     */
    private function calculateSunTimes(Carbon $dt, float $lat, float $lon): array
    {
        $ts = $dt->copy()->setTime(12, 0)->timestamp;
        $sunInfo = date_sun_info($ts, $lat, $lon);

        $sunrise = isset($sunInfo['sunrise']) && is_int($sunInfo['sunrise'])
            ? Carbon::createFromTimestamp($sunInfo['sunrise'], $dt->timezone)
            : $dt->copy()->setTime(6, 30);

        $sunset = isset($sunInfo['sunset']) && is_int($sunInfo['sunset'])
            ? Carbon::createFromTimestamp($sunInfo['sunset'], $dt->timezone)
            : $dt->copy()->setTime(18, 0);

        return [$sunrise, $sunset];
    }
}
