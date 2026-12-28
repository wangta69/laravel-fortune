<?php

namespace Pondol\Fortune\Services\Vedic;

class VedicStrengthService
{
    // 고양(Exalted) 별자리 인덱스 & 정점 도수
    private const EXALTATION = [
        'sun' => ['sign' => 0, 'deg' => 10],
        'moon' => ['sign' => 1, 'deg' => 3],
        'mars' => ['sign' => 9, 'deg' => 28],
        'mercury' => ['sign' => 5, 'deg' => 15],
        'jupiter' => ['sign' => 3, 'deg' => 5],
        'venus' => ['sign' => 11, 'deg' => 27],
        'saturn' => ['sign' => 6, 'deg' => 20],
    ];

    // 본궁(Own Sign) 별자리 인덱스
    private const OWN_SIGNS = [
        'sun' => [4],
        'moon' => [3],
        'mars' => [0, 7],
        'mercury' => [2, 5],
        'jupiter' => [8, 11],
        'venus' => [1, 6],
        'saturn' => [9, 10],
    ];

    // 연소(Combust) 허용 각도
    private const COMBUST_ORB = [
        'moon' => 12.0,
        'mars' => 17.0,
        'mercury' => 14.0,
        'jupiter' => 11.0,
        'venus' => 10.0,
        'saturn' => 15.0,
    ];

    // 샤드발라 최소 요구치 (Virupas, BPHS 표준)
    private const SHADBALA_REQUIRED = [
        'sun' => 390.0,
        'moon' => 360.0,
        'mars' => 300.0,
        'mercury' => 420.0,
        'jupiter' => 390.0,
        'venus' => 330.0,
        'saturn' => 300.0,
    ];

    // 천성적 강도 (Naisargika Bala, Virupas)
    private const NAISARGIKA_BALA = [
        'sun' => 60.0,
        'moon' => 51.43,
        'venus' => 42.86,
        'jupiter' => 34.29,
        'mercury' => 25.71,
        'mars' => 17.14,
        'saturn' => 8.57,
    ];

    /**
     * PRO 종합 분석: 어스펙트 + 행성 품위 + 샤드발라(6가지 힘) + 길흉 요가 판독
     */
    public function analyze(array $chart): array
    {
        $planets = $chart['planets'];
        $aspects = $this->calculateAspects($planets);
        $dignities = $this->evaluateDignities($planets);
        $shadbala = $this->calculateShadbala($planets, $dignities, $aspects);
        $yogas = $this->detectYogas($chart, $dignities);

        return [
            'dignities' => $dignities,
            'aspects' => $aspects,
            'shadbala' => $shadbala,
            'yogas' => $yogas,
        ];
    }

    /**
     * D1 베딕 어스펙트 (Drishti)
     */
    public function calculateAspects(array $planets): array
    {
        $result = [];

        foreach ($planets as $key => $p) {
            $fromHouse = $p['house'];
            $offsets = match ($key) {
                'mars' => [4, 7, 8],
                'jupiter', 'rahu', 'ketu' => [5, 7, 9],
                'saturn' => [3, 7, 10],
                default => [7],
            };

            $targetHouses = array_map(fn ($off) => (($fromHouse + $off - 2) % 12) + 1, $offsets);
            $aspectedPlanets = [];

            foreach ($planets as $otherKey => $other) {
                if ($otherKey !== $key && in_array($other['house'], $targetHouses, true)) {
                    $aspectedPlanets[] = $other['meta']['ko'];
                }
            }

            $result[$key] = [
                'planet' => $p['meta']['ko'],
                'from_house' => $fromHouse,
                'target_houses' => $targetHouses,
                'aspected_planets' => $aspectedPlanets,
            ];
        }

        return $result;
    }

    /**
     * 행성 품위 (고양/본궁/쇠약/연소) 판별
     */
    private function evaluateDignities(array $planets): array
    {
        $sunLon = $planets['sun']['sidereal_lon'];
        $dignities = [];

        foreach ($planets as $key => $p) {
            $sign = $p['d1_sign'];
            $status = '평범 (보통)';
            $score = 50;

            if (isset(self::EXALTATION[$key])) {
                $exSign = self::EXALTATION[$key]['sign'];
                $debSign = ($exSign + 6) % 12;

                if ($sign === $exSign) {
                    $status = '고양 (최강)';
                    $score = 100;
                } elseif ($sign === $debSign) {
                    $status = '쇠약 (약화)';
                    $score = 15;
                } elseif (in_array($sign, self::OWN_SIGNS[$key], true)) {
                    $status = '본궁 (자좌)';
                    $score = 85;
                }
            } elseif ($key === 'rahu') {
                if (in_array($sign, [1, 2], true)) {
                    $status = '고양 (강화)';
                    $score = 85;
                } elseif (in_array($sign, [7, 8], true)) {
                    $status = '쇠약 (약화)';
                    $score = 25;
                }
            } elseif ($key === 'ketu') {
                if (in_array($sign, [7, 8], true)) {
                    $status = '고양 (강화)';
                    $score = 85;
                } elseif (in_array($sign, [1, 2], true)) {
                    $status = '쇠약 (약화)';
                    $score = 25;
                }
            }

            // 연소(Combust) 체크
            $isCombust = false;
            if (isset(self::COMBUST_ORB[$key])) {
                $diff = abs($p['sidereal_lon'] - $sunLon);
                if ($diff > 180.0) {
                    $diff = 360.0 - $diff;
                }
                if ($diff <= self::COMBUST_ORB[$key]) {
                    $isCombust = true;
                }
            }

            $dignities[$key] = [
                'status' => $status,
                'score' => $score,
                'is_combust' => $isCombust,
            ];
        }

        return $dignities;
    }

    /**
     * 샤드발라 (Shadbala: 행성의 6가지 힘 계산, 7개 실체 행성)
     */
    private function calculateShadbala(array $planets, array $dignities, array $aspects): array
    {
        $benefics = ['jupiter', 'venus', 'moon', 'mercury'];
        $out = [];

        foreach (self::SHADBALA_REQUIRED as $key => $req) {
            $p = $planets[$key];
            $house = $p['house'];

            // 1. Sthana Bala (위치의 힘: 고양점 거리 + 켄드라 하우스 가산)
            $ex = self::EXALTATION[$key];
            $debLon = (($ex['sign'] + 6) % 12) * 30.0 + $ex['deg'];
            $distFromDeb = abs($p['sidereal_lon'] - $debLon);
            if ($distFromDeb > 180.0) {
                $distFromDeb = 360.0 - $distFromDeb;
            }
            $uchchaBala = ($distFromDeb / 180.0) * 60.0;
            $kendraBala = in_array($house, [1, 4, 7, 10], true) ? 60.0 : (in_array($house, [2, 5, 8, 11], true) ? 30.0 : 15.0);
            $sthana = $uchchaBala + $kendraBala + ($dignities[$key]['score'] * 0.6);

            // 2. Dig Bala (방향의 힘: 각 행성별 최고 방위 하우스)
            $bestDigHouse = match ($key) {
                'jupiter', 'mercury' => 1,
                'moon', 'venus' => 4,
                'saturn' => 7,
                'sun', 'mars' => 10,
            };
            $houseDist = abs($house - $bestDigHouse);
            if ($houseDist > 6) {
                $houseDist = 12 - $houseDist;
            }
            $dig = (1.0 - ($houseDist / 6.0)) * 60.0;

            // 3. Kala Bala (시간/주기 보너스 근사)
            $kala = in_array($key, ['sun', 'jupiter', 'venus'], true) ? 55.0 : 45.0;
            if ($key === 'moon') {
                $sunMoonDiff = abs($planets['moon']['sidereal_lon'] - $planets['sun']['sidereal_lon']);
                if ($sunMoonDiff > 180.0) {
                    $sunMoonDiff = 360.0 - $sunMoonDiff;
                }
                $kala = ($sunMoonDiff / 180.0) * 60.0; // 보름달에 가까울수록 강함
            }

            // 4. Chesta Bala (운동의 힘: 역행/속도)
            $chesta = $p['is_retrograde'] ? 60.0 : 35.0;
            if ($key === 'sun' || $key === 'moon') {
                $chesta = 45.0;
            }

            // 5. Naisargika Bala (천성적 밝기)
            $naisargika = self::NAISARGIKA_BALA[$key];

            // 6. Drik Bala (어스펙트 가감)
            $drik = 20.0;
            foreach ($aspects as $otherKey => $asp) {
                if ($otherKey !== $key && in_array($house, $asp['target_houses'], true)) {
                    $drik += in_array($otherKey, $benefics, true) ? 15.0 : -12.0;
                }
            }
            $drik = max(0.0, $drik);

            $totalVirupas = round($sthana + $dig + $kala + $chesta + $naisargika + $drik, 1);
            $ratioPercent = (int) round(($totalVirupas / $req) * 100);

            $out[$key] = [
                'meta' => $p['meta'],
                'total_virupas' => $totalVirupas,
                'rupas' => round($totalVirupas / 60.0, 2),
                'required' => $req,
                'strength_percent' => $ratioPercent,
                'is_strong' => $ratioPercent >= 100,
                'components' => [
                    '위치(Sthana)' => round($sthana, 1),
                    '방위(Dig)' => round($dig, 1),
                    '시간(Kala)' => round($kala, 1),
                    '운동(Chesta)' => round($chesta, 1),
                    '고유(Naisargika)' => round($naisargika, 1),
                    '시선(Drik)' => round($drik, 1),
                ],
            ];
        }

        return $out;
    }

    /**
     * 대표 길흉 요가(격국) 및 도샤 자동 판독
     */
    private function detectYogas(array $chart, array $dignities): array
    {
        $p = $chart['planets'];
        $lagnaSign = $chart['lagna']['sign'];
        $yogas = [];

        $add = function (string $slug, string $name, string $type, string $summary) use (&$yogas) {
            $yogas[] = compact('slug', 'name', 'type', 'summary');
        };

        // 1. 가자케사리 요가 (목성이 달로부터 1, 4, 7, 10번째 별자리에 위치)
        $juFromMo = (($p['jupiter']['d1_sign'] - $p['moon']['d1_sign'] + 12) % 12) + 1;
        if (in_array($juFromMo, [1, 4, 7, 10], true)) {
            $add('gajakesari', '가자케사리 요가 (Gajakesari Yoga)', '길격', '지혜와 명예, 귀인의 도움을 받아 사회적 명성과 풍요를 누리는 대표적인 길성 배치입니다.');
        }

        // 2. 부다디티야 요가 (태양과 수성이 같은 별자리 합)
        if ($p['sun']['d1_sign'] === $p['mercury']['d1_sign']) {
            $add('budhaditya', '부다디티야 요가 (Budhaditya Yoga)', '길격', '명석한 두뇌와 언어·기획 능력을 갖추어 학업, 전문직, 사업 분야에서 두각을 나타내는 지성의 배치입니다.');
        }

        // 3. 찬드라-망갈라 요가 (달과 화성이 같은 별자리 합)
        if ($p['moon']['d1_sign'] === $p['mars']['d1_sign']) {
            $add('chandra-mangala', '찬드라-망갈라 요가', '길격', '강한 추진력과 재물 감각을 지녀 스스로의 힘으로 부를 일구는 에너지 넘치는 배치입니다.');
        }

        // 4. 판차 마하푸루샤 5대 영웅 요가 (화·수·목·금·토가 켄드라 1,4,7,10하우스에서 고양 또는 본궁일 때)
        $mahapurushaMap = [
            'mars' => ['루차카 요가 (Ruchaka)', '강인한 리더십과 결단력, 승부사 기질로 조직을 이끄는 영웅의 배치입니다.'],
            'mercury' => ['바드라 요가 (Bhadra)', '뛰어난 언변과 지성, 외교력을 바탕으로 재물과 명예를 쌓는 학자·전략가의 배치입니다.'],
            'jupiter' => ['함사 요가 (Hamsa)', '고결한 품성과 도덕적 지혜를 지녀 많은 이들의 존경과 행운을 받는 성인의 배치입니다.'],
            'venus' => ['말라비야 요가 (Malavya)', '예술적 감각과 우아한 매력, 물질적 풍요와 행복한 인연을 누리는 호화로운 배치입니다.'],
            'saturn' => ['샤샤 요가 (Sasa)', '엄격한 자기 관리와 뚝심으로 시간이 흐를수록 거대한 권위와 조직을 장악하는 대기만성형 배치입니다.'],
        ];
        foreach ($mahapurushaMap as $key => [$yName, $yDesc]) {
            if (in_array($p[$key]['house'], [1, 4, 7, 10], true) && $dignities[$key]['score'] >= 85) {
                $add("mahapurusha-{$key}", $yName, '대길격', $yDesc);
            }
        }

        // 5. 라자 요가 & 다나 요가 (대표 지배성 결합 체크: 1·4·7·10 지배성 & 5·9 지배성 합, 2·11 지배성 합)
        $getHouseLord = fn (int $h) => VedicChartService::RASHIS[($lagnaSign + $h - 1) % 12]['lord'];
        $lord1 = $getHouseLord(1);
        $lord2 = $getHouseLord(2);
        $lord5 = $getHouseLord(5);
        $lord9 = $getHouseLord(9);
        $lord10 = $getHouseLord(10);
        $lord11 = $getHouseLord(11);

        if ($p[$lord9]['d1_sign'] === $p[$lord10]['d1_sign']) {
            $add('dharmakarmadhipati', '다르마-카르마디파티 라자 요가', '대길격', '행운(9H)과 직업(10H)의 주인이 만나 사회적 성공과 천직을 동시에 거머쥐는 최고위 길격입니다.');
        } elseif ($p[$lord1]['d1_sign'] === $p[$lord5]['d1_sign'] || $p[$lord1]['d1_sign'] === $p[$lord9]['d1_sign']) {
            $add('raja-yoga', '라자 요가 (Raja Yoga)', '길격', '타고난 자신감과 행운의 기운이 하나로 맞물려 위기 속에서도 상승세를 타는 성공의 배치입니다.');
        }

        if ($p[$lord2]['d1_sign'] === $p[$lord11]['d1_sign'] || $p[$lord2]['house'] === 11 || $p[$lord11]['house'] === 2) {
            $add('dhana-yoga', '다나 요가 (Dhana Yoga · 재물격)', '길격', '축적의 기운(2H)과 수익의 기운(11H)이 연결되어 재물이 모이고 자산이 불어나는 재물운 배치입니다.');
        }

        // 6. 케마드루마 도샤 (달 앞뒤 2·12하우스에 태양·라후·케투 제외 행성이 전무한 경우)
        $moonSign = $p['moon']['d1_sign'];
        $prevSign = ($moonSign + 11) % 12;
        $nextSign = ($moonSign + 1) % 12;
        $flanked = false;
        foreach (['mars', 'mercury', 'jupiter', 'venus', 'saturn'] as $checkKey) {
            if (in_array($p[$checkKey]['d1_sign'], [$prevSign, $nextSign], true)) {
                $flanked = true;
                break;
            }
        }
        if (! $flanked && ! in_array($p['moon']['house'], [1, 4, 7, 10], true)) {
            $add('kemadruma', '케마드루마 도샤 (고독과 독립)', '주의', '내면에 고독감을 느끼기 쉬우나, 역설적으로 타인에게 의존하지 않고 자수성가하는 독립적 기운이 강합니다.');
        }

        // 7. 구루 찬달 요가 (목성과 라후가 같은 별자리 합)
        if ($p['jupiter']['d1_sign'] === $p['rahu']['d1_sign']) {
            $add('guru-chandal', '구루 찬달 요가', '혼합', '기존 틀을 깨는 파격적인 아이디어와 야망이 넘치지만, 원칙과 도덕적 기준을 잘 지키는 것이 중요합니다.');
        }

        // 8. 칼 사르파 도샤 (7개 행성이 모두 라후-케투 한쪽 반원에만 몰려 있는 경우)
        $rahuLon = $p['rahu']['sidereal_lon'];
        $ketuLon = $p['ketu']['sidereal_lon'];
        $sideA = true;
        $sideB = true;
        foreach (['sun', 'moon', 'mars', 'mercury', 'jupiter', 'venus', 'saturn'] as $k) {
            $lon = $p[$k]['sidereal_lon'];
            $inRahuToKetu = ($rahuLon < $ketuLon)
                ? ($lon >= $rahuLon && $lon <= $ketuLon)
                : ($lon >= $rahuLon || $lon <= $ketuLon);
            if (! $inRahuToKetu) {
                $sideA = false;
            } else {
                $sideB = false;
            }
        }
        if ($sideA || $sideB) {
            $add('kaal-sarp', '칼 사르파 도샤 (Kaal Sarp)', '특수격', '인생의 굴곡과 극적인 반전이 강한 카르마적 배치로, 한 분야에 깊이 몰입하면 큰 성취를 이룹니다.');
        }

        return $yogas;
    }
}
