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

    /**
     * 흐름도 상단 밴드용 행성 키워드 (참고 차트 스타일)
     */
    public const PLANET_KEYWORDS = [
        'sun' => '권위·명예·도약',
        'moon' => '감성·변화·공감',
        'mars' => '추진·돌파·경쟁',
        'mercury' => '결실·실속·안정',
        'jupiter' => '성장·배움·기회',
        'venus' => '여유·온기·조화',
        'saturn' => '정리·책임·재건',
        'rahu' => '확장·방황·변동',
        'ketu' => '비움·내면·전환',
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

    /**
     * 0~100세 빔쇼타리 다샤 인생 흐름도(SVG) 데이터 생성
     * - 행성 기능(상승궁 기준) + 샤드발라/품위 + 안타르다샤 세운 변동을 반영한 해석적 흐름선
     */
    public function buildLifeFlowChart(
        array $dasha,
        array $chart,
        array $strength,
        string $birthDate,
        int $maxAge = 100
    ): array {
        $birth = Carbon::parse($birthDate)->startOfDay();
        $now = Carbon::now()->startOfDay();
        $lagnaSign = $chart['lagna']['sign'];
        $currentAge = round(max(0.0, $birth->diffInDays($now, false) / self::DAYS_PER_YEAR), 2);

        // 행성별 해석적 기능 점수 미리 계산 (18~88 범위)
        $planetScores = [];
        foreach (array_keys(self::DASHA_YEARS) as $lord) {
            $planetScores[$lord] = $this->getPlanetFunctionalScore($lord, $lagnaSign, $chart, $strength);
        }

        $bands = [];
        $points = [];
        $transitions = [];

        foreach ($dasha['timeline'] as $idx => $maha) {
            $start = Carbon::parse($maha['start_date']);
            $end = Carbon::parse($maha['end_date']);

            $startAge = max(0.0, $birth->diffInDays($start, false) / self::DAYS_PER_YEAR);
            $endAge = $birth->diffInDays($end, false) / self::DAYS_PER_YEAR;

            if ($startAge >= $maxAge) {
                break;
            }

            $clippedEndAge = min((float) $maxAge, $endAge);
            $lord = $maha['lord'];
            $mahaScore = $planetScores[$lord];

            $bands[] = [
                'lord' => $lord,
                'ko' => $maha['meta']['ko'],
                'en' => ucfirst($lord),
                'color' => $maha['meta']['color'],
                'keyword' => self::PLANET_KEYWORDS[$lord] ?? '',
                'start_age' => round($startAge, 2),
                'end_age' => round($clippedEndAge, 2),
                'start_year' => $start->year,
                'end_year' => $end->year,
                'period_short' => substr((string) $start->year, 2).'~'.substr((string) $end->year, 2),
                'period_full' => $start->year.'~'.$end->year,
                'score' => $mahaScore,
                'is_current' => (bool) $maha['is_current'],
            ];

            // 전환점 마커 (출생 직후 0세 제외)
            if ($idx > 0 && $startAge > 0.5 && $startAge < $maxAge - 1) {
                $transitions[] = [
                    'age' => round($startAge, 2),
                    'ym' => $start->format('Y.m'),
                    'label' => $maha['meta']['ko'].' 전환',
                    'color' => $maha['meta']['color'],
                    'score' => $mahaScore,
                ];
            }

            // 안타르다샤(세운) 중점들을 곡선 좌표로 추가
            foreach ($maha['antardashas'] as $adIdx => $ad) {
                $adStart = Carbon::parse($ad['start_date']);
                $adEnd = Carbon::parse($ad['end_date']);
                $aStartAge = max(0.0, $birth->diffInDays($adStart, false) / self::DAYS_PER_YEAR);
                $aEndAge = $birth->diffInDays($adEnd, false) / self::DAYS_PER_YEAR;

                if ($aStartAge > $maxAge) {
                    break;
                }

                $midAge = min((float) $maxAge, ($aStartAge + min((float) $maxAge, $aEndAge)) / 2.0);
                $adScore = $planetScores[$ad['lord']];

                // 대운 70% + 세운 30% + 자연스러운 리듬 파동
                $blended = ($mahaScore * 0.70) + ($adScore * 0.30);
                $wave = sin(($adIdx + 1) * 1.1) * 3.5;
                $finalScore = round(max(12.0, min(92.0, $blended + $wave)), 1);

                $points[] = [
                    'age' => round($midAge, 2),
                    'score' => $finalScore,
                ];
            }
        }

        // 시작점(0세)과 끝점(100세) 부드럽게 보정
        if (! empty($points)) {
            if ($points[0]['age'] > 0.1) {
                array_unshift($points, ['age' => 0.0, 'score' => $points[0]['score']]);
            }
            $last = end($points);
            if ($last['age'] < $maxAge - 0.1) {
                $points[] = ['age' => (float) $maxAge, 'score' => $last['score']];
            }
        }

        // 전환점의 실제 곡선 높이(Y값)를 인접 포인트에서 보간
        foreach ($transitions as &$tr) {
            $tr['score'] = $this->interpolateScoreAtAge($points, $tr['age']);
        }
        unset($tr);

        $currentScore = $this->interpolateScoreAtAge($points, min((float) $maxAge, $currentAge));
        $currentMahaLabel = isset($dasha['current_mahadasha']['meta']['ko'])
            ? $dasha['current_mahadasha']['meta']['ko'].' 다샤'
            : '';

        return [
            'max_age' => $maxAge,
            'current_age' => $currentAge,
            'current_age_int' => (int) floor($currentAge),
            'current_ym' => $now->format('Y.m'),
            'current_score' => $currentScore,
            'current_maha_label' => $currentMahaLabel,
            'bands' => $bands,
            'points' => $points,
            'transitions' => $transitions,
        ];
    }

    /**
     * 상승궁(Lagna) 기준 행성 기능 + 품위 + 샤드발라 해석 점수 (18~88)
     */
    private function getPlanetFunctionalScore(string $lord, int $lagnaSign, array $chart, array $strength): float
    {
        $score = 52.0;

        if (in_array($lord, ['rahu', 'ketu'], true)) {
            $house = $chart['planets'][$lord]['house'] ?? 1;
            $score += match (true) {
                in_array($house, [3, 6, 10, 11], true) => 10.0,
                in_array($house, [1, 5, 9], true) => 8.0,
                in_array($house, [8, 12], true) => -14.0,
                default => -4.0,
            };
            // 라후는 확장·변동, 케투는 비움·내면의 특성 반영
            $score += ($lord === 'rahu') ? -2.0 : -4.0;
        } else {
            // 해당 행성이 지배하는 하우스 목록
            $ruledHouses = [];
            for ($h = 1; $h <= 12; $h++) {
                $signIdx = ($lagnaSign + $h - 1) % 12;
                if (VedicChartService::RASHIS[$signIdx]['lord'] === $lord) {
                    $ruledHouses[] = $h;
                }
            }

            $hasKendra = ! empty(array_intersect($ruledHouses, [4, 7, 10]));
            $hasTrikona = ! empty(array_intersect($ruledHouses, [5, 9]));

            foreach ($ruledHouses as $h) {
                $score += match ($h) {
                    1 => 16.0,
                    5, 9 => 18.0,
                    4, 7, 10 => 7.0,
                    2, 11 => 5.0,
                    3 => -3.0,
                    6, 8, 12 => -13.0,
                    default => 0.0,
                };
            }

            // 요가카라카 (켄드라 + 트리코나 동시 지배) 보너스
            if ($hasKendra && $hasTrikona) {
                $score += 10.0;
            }
        }

        // 품위 (고양/본궁/쇠약/연소) 보정
        $dig = $strength['dignities'][$lord] ?? null;
        if ($dig) {
            if ($dig['score'] >= 100) {
                $score += 10.0;
            } elseif ($dig['score'] >= 85) {
                $score += 6.0;
            } elseif ($dig['score'] <= 25) {
                $score -= 10.0;
            }
            if (! empty($dig['is_combust'])) {
                $score -= 5.0;
            }
        }

        // 샤드발라 강약 보정
        if (isset($strength['shadbala'][$lord])) {
            $pct = (float) $strength['shadbala'][$lord]['strength_percent'];
            $score += max(-10.0, min(12.0, ($pct - 100.0) * 0.22));
        }

        return round(max(18.0, min(88.0, $score)), 1);
    }

    private function interpolateScoreAtAge(array $points, float $age): float
    {
        if (empty($points)) {
            return 50.0;
        }
        if ($age <= $points[0]['age']) {
            return $points[0]['score'];
        }
        for ($i = 0; $i < count($points) - 1; $i++) {
            $p1 = $points[$i];
            $p2 = $points[$i + 1];
            if ($age >= $p1['age'] && $age <= $p2['age']) {
                $span = $p2['age'] - $p1['age'];
                $ratio = $span > 0 ? ($age - $p1['age']) / $span : 0.0;

                return round($p1['score'] + ($p2['score'] - $p1['score']) * $ratio, 1);
            }
        }

        return end($points)['score'];
    }
}
