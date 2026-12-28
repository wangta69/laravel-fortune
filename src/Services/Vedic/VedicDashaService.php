<?php

namespace Pondol\Fortune\Services\Vedic;

use Carbon\Carbon;

class VedicDashaService
{
    /**
     * 빔쇼타리 다샤 120년 표준 순서 및 기간(년)
     */
    public const DASHA_YEARS = [
        'ketu' => 7,
        'venus' => 20,
        'sun' => 6,
        'moon' => 10,
        'mars' => 7,
        'rahu' => 18,
        'jupiter' => 16,
        'saturn' => 19,
        'mercury' => 17,
    ];

    private const DAYS_PER_YEAR = 365.2425;

    public function __construct(
        protected AstronomyCalculator $astro,
        protected VedicChartService $chartService
    ) {}

    /**
     * 출생 차트 기반 120년 빔쇼타리 다샤 & 현재 진행 중인 마하다샤/안타르다샤 산출
     */
    public function calculateVimshottariDasha(string $birthDate, float $moonSiderealLon, ?string $targetDate = null): array
    {
        $birth = Carbon::parse($birthDate)->startOfDay();
        $target = $targetDate ? Carbon::parse($targetDate)->startOfDay() : Carbon::now()->startOfDay();

        // 달의 낙샤트라 내 진행 비율 계산 (1 낙샤트라 = 800분)
        $totalMinutes = $moonSiderealLon * 60.0;
        $nakIdx = min(26, (int) floor($totalMinutes / 800.0));
        $elapsedMinutes = $totalMinutes - ($nakIdx * 800.0);
        $elapsedRatio = $elapsedMinutes / 800.0;

        $order = array_keys(self::DASHA_YEARS);
        $startLord = VedicChartService::NAKSHATRAS[$nakIdx]['lord'];
        $startPos = array_search($startLord, $order, true);

        // 첫 번째 마하다샤의 이론적 시작일(출생 이전) 계산 -> 안타르다샤 경계를 정확히 맞추기 위함
        $firstYears = self::DASHA_YEARS[$startLord];
        $elapsedDays = (int) round($firstYears * self::DAYS_PER_YEAR * $elapsedRatio);
        $cursor = $birth->copy()->subDays($elapsedDays);

        $mahadashas = [];
        $currentMaha = null;
        $currentAntar = null;

        // 총 9개 행성 순환 (120년)
        for ($i = 0; $i < 9; $i++) {
            $lord = $order[($startPos + $i) % 9];
            $years = self::DASHA_YEARS[$lord];
            $totalDays = (int) round($years * self::DAYS_PER_YEAR);

            $rawStart = $cursor->copy();
            $end = $cursor->copy()->addDays($totalDays);
            $effectiveStart = $rawStart->lt($birth) ? $birth->copy() : $rawStart->copy();

            // 해당 마하다샤 내부의 9개 안타르다샤(세운) 생성
            $antardashas = $this->buildAntardashas($lord, $years, $rawStart, $birth);

            $item = [
                'lord' => $lord,
                'meta' => VedicChartService::PLANET_META[$lord],
                'years' => $years,
                'start_date' => $effectiveStart->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'is_current' => $target->gte($effectiveStart) && $target->lt($end),
                'antardashas' => $antardashas,
            ];

            if ($item['is_current']) {
                $currentMaha = $item;
                foreach ($antardashas as $ad) {
                    if ($target->gte(Carbon::parse($ad['start_date'])) && $target->lt(Carbon::parse($ad['end_date']))) {
                        $currentAntar = $ad;
                        break;
                    }
                }
            }

            $mahadashas[] = $item;
            $cursor = $end;
        }

        return [
            'birth_nakshatra' => VedicChartService::NAKSHATRAS[$nakIdx],
            'balance_years_at_birth' => round($firstYears * (1.0 - $elapsedRatio), 2),
            'current_mahadasha' => $currentMaha,
            'current_antardasha' => $currentAntar,
            'timeline' => $mahadashas,
        ];
    }

    private function buildAntardashas(string $mahaLord, int $mahaYears, Carbon $mahaRawStart, Carbon $birth): array
    {
        $order = array_keys(self::DASHA_YEARS);
        $pos = array_search($mahaLord, $order, true);
        $cursor = $mahaRawStart->copy();
        $list = [];

        for ($j = 0; $j < 9; $j++) {
            $antarLord = $order[($pos + $j) % 9];
            $antarYears = ($mahaYears * self::DASHA_YEARS[$antarLord]) / 120.0;
            $days = (int) round($antarYears * self::DAYS_PER_YEAR);

            $start = $cursor->copy();
            $end = $cursor->copy()->addDays($days);
            $cursor = $end;

            // 출생 이전에 이미 끝난 구간은 제외
            if ($end->lte($birth)) {
                continue;
            }

            $effectiveStart = $start->lt($birth) ? $birth->copy() : $start;
            $list[] = [
                'lord' => $antarLord,
                'meta' => VedicChartService::PLANET_META[$antarLord],
                'start_date' => $effectiveStart->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ];
        }

        return $list;
    }

    /**
     * 인도식 삼재 '사데 사티(Sade Sati, 7.5년)' & 다이야(소삼재) + 오늘의 주요 행성 트랜짓 판독
     */
    public function evaluateSadeSatiAndTransit(int $natalMoonSign, ?string $targetDate = null): array
    {
        $dateStr = $targetDate ? Carbon::parse($targetDate)->format('Y-m-d H:i') : Carbon::now()->format('Y-m-d H:i');
        $transit = $this->astro->calculate($dateStr);

        $saturnLon = $transit['planets']['saturn']['sidereal_lon'];
        $jupiterLon = $transit['planets']['jupiter']['sidereal_lon'];
        $rahuLon = $transit['planets']['rahu']['sidereal_lon'];

        $saturnSign = (int) floor($saturnLon / 30.0) % 12;
        $jupiterSign = (int) floor($jupiterLon / 30.0) % 12;
        $rahuSign = (int) floor($rahuLon / 30.0) % 12;

        // 출생 달 기준 트랜짓 위치 (1~12하우스)
        $saturnHouseFromMoon = (($saturnSign - $natalMoonSign + 12) % 12) + 1;
        $jupiterHouseFromMoon = (($jupiterSign - $natalMoonSign + 12) % 12) + 1;
        $rahuHouseFromMoon = (($rahuSign - $natalMoonSign + 12) % 12) + 1;

        $sadeSatiPhase = match ($saturnHouseFromMoon) {
            12 => ['active' => true, 'phase' => 1, 'label' => '1단계 (진입기 · 들삼재)', 'desc' => '토성이 달의 12하우스에 진입해 삶의 환경 변화와 내면의 정리, 지출 관리를 요구하는 시기입니다.'],
            1 => ['active' => true, 'phase' => 2, 'label' => '2단계 (절정기 · 눌삼재)', 'desc' => '토성이 출생 달 위를 직접 통과하며 책임감, 인내, 인간관계 재편이 강하게 일어나는 핵심 시기입니다.'],
            2 => ['active' => true, 'phase' => 3, 'label' => '3단계 (마무리 · 날삼재)', 'desc' => '토성이 2하우스로 이동하며 그동안의 시련을 정리하고 재정·가정의 기반을 다지는 마무리 단계입니다.'],
            default => ['active' => false, 'phase' => 0, 'label' => '비해당 (평온기)', 'desc' => '현재 사데 사티 기간이 아닙니다. 토성의 압박에서 벗어나 자유롭게 도약할 수 있는 시기입니다.'],
        };

        // 소삼재 (Dhaiya / Kantaka Shani): 달 기준 4, 8하우스
        $dhaiya = in_array($saturnHouseFromMoon, [4, 8], true)
            ? ['active' => true, 'house' => $saturnHouseFromMoon, 'label' => $saturnHouseFromMoon === 4 ? '4하우스 다이야 (가정·주거 변동)' : '8하우스 아슈타마 샤니 (건강·돌발 변수 주의)']
            : ['active' => false, 'house' => 0, 'label' => '비해당'];

        // 목성(행운의 행성) 길흉 위치: 달 기준 2, 5, 7, 9, 11하우스가 대길
        $jupiterFavorable = in_array($jupiterHouseFromMoon, [2, 5, 7, 9, 11], true);

        return [
            'checked_at' => $dateStr,
            'natal_moon_rashi' => VedicChartService::RASHIS[$natalMoonSign],
            'sade_sati' => $sadeSatiPhase,
            'dhaiya' => $dhaiya,
            'transit' => [
                'saturn' => [
                    'rashi' => VedicChartService::RASHIS[$saturnSign],
                    'house_from_moon' => $saturnHouseFromMoon,
                    'is_retrograde' => $transit['planets']['saturn']['is_retrograde'],
                ],
                'jupiter' => [
                    'rashi' => VedicChartService::RASHIS[$jupiterSign],
                    'house_from_moon' => $jupiterHouseFromMoon,
                    'is_favorable' => $jupiterFavorable,
                    'is_retrograde' => $transit['planets']['jupiter']['is_retrograde'],
                ],
                'rahu' => [
                    'rashi' => VedicChartService::RASHIS[$rahuSign],
                    'house_from_moon' => $rahuHouseFromMoon,
                ],
            ],
        ];
    }
}
