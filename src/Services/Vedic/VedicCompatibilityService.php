<?php

namespace Pondol\Fortune\Services\Vedic;

class VedicCompatibilityService
{
    // 14종 요니 동물 인덱스 (0~13)
    private const YONI_NAMES = [
        0 => '말', 1 => '코끼리', 2 => '양', 3 => '뱀', 4 => '개', 5 => '고양이', 6 => '쥐',
        7 => '소', 8 => '물소', 9 => '호랑이', 10 => '사슴', 11 => '원숭이', 12 => '몽구스', 13 => '사자',
    ];

    // 27 낙샤트라(0~26) -> [yoni_idx, gender(M/F)]
    private const NAK_YONI = [
        [0, 'M'], [1, 'M'], [2, 'F'], [3, 'M'], [3, 'F'], [4, 'F'], [5, 'F'], [2, 'M'], [5, 'M'],
        [6, 'M'], [6, 'F'], [7, 'M'], [8, 'F'], [9, 'F'], [8, 'M'], [9, 'M'], [10, 'F'], [10, 'M'],
        [4, 'M'], [11, 'M'], [12, 'M'], [11, 'F'], [13, 'F'], [0, 'F'], [13, 'M'], [7, 'F'], [1, 'F'],
    ];

    // 7쌍의 요니 천적 관계 (0점)
    private const YONI_ENEMIES = [
        [0, 8], [1, 13], [2, 11], [3, 12], [4, 10], [5, 6], [7, 9],
    ];

    // 가나(Gana): 0=Deva(신성), 1=Manushya(인간), 2=Rakshasa(야차)
    private const NAK_GANA = [
        0, 1, 2, 1, 0, 1, 0, 0, 2,
        2, 1, 1, 0, 2, 0, 2, 0, 2,
        2, 1, 1, 0, 2, 2, 1, 1, 0,
    ];

    // 나디(Nadi): 0=Adi, 1=Madhya, 2=Antya
    private const NAK_NADI = [
        0, 1, 2, 2, 1, 0, 0, 1, 2,
        0, 1, 2, 2, 1, 0, 0, 1, 2,
        0, 1, 2, 2, 1, 0, 0, 1, 2,
    ];

    // 랏주(Rajju - 5대 인연의 끈): 0=Pada, 1=Kati, 2=Nabhi, 3=Kantha, 4=Shiro
    private const NAK_RAJJU = [
        0, 1, 2, 3, 4, 3, 2, 1, 0,
        0, 1, 2, 3, 4, 3, 2, 1, 0,
        0, 1, 2, 3, 4, 3, 2, 1, 0,
    ];

    // 베다(Vedha - 상호 충돌 낙샤트라 쌍, 0-based index)
    private const VEDHA_PAIRS = [
        [0, 17], [1, 16], [2, 15], [3, 14], [4, 22], [5, 21], [6, 20],
        [7, 19], [8, 18], [9, 26], [10, 25], [11, 24], [12, 23],
    ];

    // 행성 자연 우호 관계
    private const PLANET_REL = [
        'sun' => ['f' => ['moon', 'mars', 'jupiter'], 'n' => ['mercury'], 'e' => ['venus', 'saturn']],
        'moon' => ['f' => ['sun', 'mercury'], 'n' => ['mars', 'jupiter', 'venus', 'saturn'], 'e' => []],
        'mars' => ['f' => ['sun', 'moon', 'jupiter'], 'n' => ['venus', 'saturn'], 'e' => ['mercury']],
        'mercury' => ['f' => ['sun', 'venus'], 'n' => ['mars', 'jupiter', 'saturn'], 'e' => ['moon']],
        'jupiter' => ['f' => ['sun', 'moon', 'mars'], 'n' => ['saturn'], 'e' => ['mercury', 'venus']],
        'venus' => ['f' => ['mercury', 'saturn'], 'n' => ['mars', 'jupiter'], 'e' => ['sun', 'moon']],
        'saturn' => ['f' => ['mercury', 'venus'], 'n' => ['jupiter'], 'e' => ['sun', 'moon', 'mars']],
    ];

    /**
     * 두 사람의 차트(VedicChartService::buildChart 결과)를 비교해 통합 궁합 산출
     * $personA = 본인(또는 여성 기준), $personB = 상대방(또는 남성 기준)
     */
    public function match(array $chartA, array $chartB): array
    {
        $aMoon = $chartA['planets']['moon'];
        $bMoon = $chartB['planets']['moon'];

        $aRashi = $aMoon['d1_sign'];
        $bRashi = $bMoon['d1_sign'];
        $aNak = $aMoon['nakshatra']['index'] - 1; // 0~26
        $bNak = $bMoon['nakshatra']['index'] - 1; // 0~26

        // 1. 북인도 36점 아슈타쿠타 계산
        $ashtakoota = $this->calculateAshtakoota($aRashi, $bRashi, $aNak, $bNak, $aMoon['deg_in_sign'], $bMoon['deg_in_sign']);

        // 2. 남인도 10 포루탐 계산
        $porutham = $this->calculateTenPorutham($aRashi, $bRashi, $aNak, $bNak, $ashtakoota);

        // 3. 망갈릭 도샤 (화성 충돌) 체크
        $manglikA = $this->checkManglik($chartA);
        $manglikB = $this->checkManglik($chartB);
        $manglikStatus = $this->evaluateManglikPair($manglikA, $manglikB);

        return [
            'ashtakoota' => $ashtakoota,
            'porutham' => $porutham,
            'yoni_summary' => $ashtakoota['items']['yoni'],
            'manglik' => [
                'person_a' => $manglikA,
                'person_b' => $manglikB,
                'compatibility' => $manglikStatus,
            ],
        ];
    }

    /**
     * 북인도 8대 쿠타 (총 36점 만점)
     */
    private function calculateAshtakoota(int $aRashi, int $bRashi, int $aNak, int $bNak, float $aDeg, float $bDeg): array
    {
        // 1. Varna (1점) - 영적/직업적 가치관
        $vA = $this->getVarnaRank($aRashi);
        $vB = $this->getVarnaRank($bRashi);
        $varnaScore = ($vB >= $vA) ? 1.0 : 0.0;

        // 2. Vashya (2점) - 상호 끌림 및 주도권
        $vashyaScore = $this->getVashyaScore($aRashi, $aDeg, $bRashi, $bDeg);

        // 3. Tara (3점) - 행운과 건강의 공명
        $taraScore = $this->getTaraScore($aNak, $bNak);

        // 4. Yoni (4점) - 본능 및 속궁합 (14동물)
        $yoniResult = $this->getYoniScore($aNak, $bNak);

        // 5. Graha Maitri (5점) - 정신적·심리적 교감
        $maitriScore = $this->getGrahaMaitriScore($aRashi, $bRashi);

        // 6. Gana (6점) - 기질 및 성품 조화
        $ganaScore = $this->getGanaScore($aNak, $bNak);

        // 7. Bhakoot (7점) - 감정·경제·가정 번영
        $bhakootScore = $this->getBhakootScore($aRashi, $bRashi, $maitriScore);

        // 8. Nadi (8점) - 에너지·체질 및 2세 조화
        $nadiScore = (self::NAK_NADI[$aNak] !== self::NAK_NADI[$bNak]) ? 8.0 : 0.0;

        $total = $varnaScore + $vashyaScore + $taraScore + $yoniResult['score'] + $maitriScore + $ganaScore + $bhakootScore + $nadiScore;

        $grade = match (true) {
            $total >= 28 => ['code' => 'best', 'label' => '천생연분 (최상급 조화)'],
            $total >= 22 => ['code' => 'good', 'label' => '조화로운 인연 (우수)'],
            $total >= 18 => ['code' => 'normal', 'label' => '안정적 조화 (보통)'],
            default => ['code' => 'caution', 'label' => '서로의 배려가 필요한 인연'],
        };

        return [
            'total_score' => $total,
            'max_score' => 36,
            'percent' => (int) round(($total / 36) * 100),
            'grade' => $grade,
            'items' => [
                'varna' => ['name' => '바르나 (가치관)', 'score' => $varnaScore, 'max' => 1],
                'vashya' => ['name' => '바샤 (끌림·주도권)', 'score' => $vashyaScore, 'max' => 2],
                'tara' => ['name' => '타라 (운명의 흐름)', 'score' => $taraScore, 'max' => 3],
                'yoni' => array_merge(['name' => '요니 (본능·속궁합)', 'max' => 4], $yoniResult),
                'maitri' => ['name' => '마이트리 (정신 교감)', 'score' => $maitriScore, 'max' => 5],
                'gana' => ['name' => '가나 (성품·기질)', 'score' => $ganaScore, 'max' => 6],
                'bhakoot' => ['name' => '바쿠트 (가정·재물)', 'score' => $bhakootScore, 'max' => 7],
                'nadi' => ['name' => '나디 (생명·체질)', 'score' => $nadiScore, 'max' => 8],
            ],
        ];
    }

    /**
     * 남인도 10 포루탐 (Dasha Porutham)
     */
    private function calculateTenPorutham(int $aRashi, int $bRashi, int $aNak, int $bNak, array $ashta): array
    {
        $distNak = (($bNak - $aNak + 27) % 27) + 1; // 1~27
        $distRashi = (($bRashi - $aRashi + 12) % 12) + 1; // 1~12

        $dinaOk = $ashta['items']['tara']['score'] >= 1.5;
        $ganaOk = $ashta['items']['gana']['score'] >= 5.0;
        $mahendraOk = in_array($distNak, [4, 7, 10, 13, 16, 19, 22, 25], true);
        $streeDeerghaOk = $distNak >= 13;
        $yoniOk = $ashta['items']['yoni']['score'] >= 2.0;
        $rashiOk = ! in_array($distRashi, [2, 3, 4, 5, 6], true) || $distRashi === 1;
        $rashyadhipathiOk = $ashta['items']['maitri']['score'] >= 3.0;
        $vasyaOk = $ashta['items']['vashya']['score'] >= 1.0;
        $rajjuOk = (self::NAK_RAJJU[$aNak] !== self::NAK_RAJJU[$bNak]);

        $hasVedha = false;
        foreach (self::VEDHA_PAIRS as [$p1, $p2]) {
            if (($aNak === $p1 && $bNak === $p2) || ($aNak === $p2 && $bNak === $p1)) {
                $hasVedha = true;
                break;
            }
        }
        $vedhaOk = ! $hasVedha;

        $items = [
            'dina' => ['name' => '디나 (일상·건강)', 'match' => $dinaOk],
            'gana' => ['name' => '가나 (기질·성격)', 'match' => $ganaOk],
            'mahendra' => ['name' => '마헨드라 (번영·자손)', 'match' => $mahendraOk],
            'stree_deergha' => ['name' => '스트리 디르가 (장수·풍요)', 'match' => $streeDeerghaOk],
            'yoni' => ['name' => '요니 (육체적 조화)', 'match' => $yoniOk],
            'rashi' => ['name' => '라시 (가정 안정)', 'match' => $rashiOk],
            'rashyadhipathi' => ['name' => '라샤디파티 (지배성 우호)', 'match' => $rashyadhipathiOk],
            'vasya' => ['name' => '바샤 (애정·매력)', 'match' => $vasyaOk],
            'rajju' => ['name' => '랏주 (결혼 지속력)', 'match' => $rajjuOk],
            'vedha' => ['name' => '베다 (충돌 회피)', 'match' => $vedhaOk],
        ];

        $matchCount = count(array_filter($items, fn ($i) => $i['match']));

        return [
            'match_count' => $matchCount,
            'total_count' => 10,
            'items' => $items,
        ];
    }

    private function getVarnaRank(int $rashi): int
    {
        return match ($rashi % 4) {
            3 => 4, // 물(게,전갈,물고기) - 브라만
            0 => 3, // 불(양,사자,사수) - 크샤트리아
            1 => 2, // 흙(황소,처녀,염소) - 바이샤
            2 => 1, // 바람(쌍둥이,천칭,물병) - 수드라
        };
    }

    private function getVashyaCategory(int $rashi, float $deg): string
    {
        return match ($rashi) {
            0, 1 => 'quad',
            2, 5, 6, 10 => 'human',
            3, 11 => 'water',
            4 => 'lion',
            7 => 'insect',
            8 => ($deg < 15.0) ? 'human' : 'quad',
            9 => ($deg < 15.0) ? 'quad' : 'water',
        };
    }

    private function getVashyaScore(int $rA, float $dA, int $rB, float $dB): float
    {
        $cA = $this->getVashyaCategory($rA, $dA);
        $cB = $this->getVashyaCategory($rB, $dB);
        if ($cA === $cB) {
            return 2.0;
        }

        $pair = [$cA, $cB];
        sort($pair);
        $key = implode('-', $pair);

        return match ($key) {
            'human-quad', 'quad-water', 'human-insect', 'insect-quad', 'insect-water', 'lion-water' => 1.0,
            'human-water' => 0.5,
            default => 0.0,
        };
    }

    private function getTaraScore(int $aNak, int $bNak): float
    {
        $bad = [3, 5, 7];
        $t1 = ((($bNak - $aNak + 27) % 27) % 9) + 1;
        $t2 = ((($aNak - $bNak + 27) % 27) % 9) + 1;

        $ok1 = ! in_array($t1, $bad, true);
        $ok2 = ! in_array($t2, $bad, true);

        if ($ok1 && $ok2) {
            return 3.0;
        }
        if ($ok1 || $ok2) {
            return 1.5;
        }

        return 0.0;
    }

    private function getYoniScore(int $aNak, int $bNak): array
    {
        [$yA, $gA] = self::NAK_YONI[$aNak];
        [$yB, $gB] = self::NAK_YONI[$bNak];

        $score = 2.0;
        $relation = '무난한 조화';

        if ($yA === $yB) {
            $score = ($gA !== $gB) ? 4.0 : 3.5;
            $relation = '최상의 본능적 일치 (천생의 끌림)';
        } else {
            $isEnemy = false;
            foreach (self::YONI_ENEMIES as [$e1, $e2]) {
                if (($yA === $e1 && $yB === $e2) || ($yA === $e2 && $yB === $e1)) {
                    $isEnemy = true;
                    break;
                }
            }
            if ($isEnemy) {
                $score = 0.0;
                $relation = '상충 관계 (감정적 템포 조율 필요)';
            } else {
                // 친화 그룹 체크 (사자/개/고양이 등 일반 중립~우호)
                $friendly = [[0, 11], [1, 2], [4, 13], [6, 10], [7, 8]];
                foreach ($friendly as [$f1, $f2]) {
                    if (($yA === $f1 && $yB === $f2) || ($yA === $f2 && $yB === $f1)) {
                        $score = 3.0;
                        $relation = '우호적 끌림 (자연스러운 호흡)';
                        break;
                    }
                }
            }
        }

        return [
            'score' => $score,
            'animal_a' => self::YONI_NAMES[$yA].($gA === 'M' ? '(수)' : '(암)'),
            'animal_b' => self::YONI_NAMES[$yB].($gB === 'M' ? '(수)' : '(암)'),
            'relation' => $relation,
        ];
    }

    private function getGrahaMaitriScore(int $rA, int $rB): float
    {
        $lA = VedicChartService::RASHIS[$rA]['lord'];
        $lB = VedicChartService::RASHIS[$rB]['lord'];
        if ($lA === $lB) {
            return 5.0;
        }

        $relAB = $this->planetAttitude($lA, $lB);
        $relBA = $this->planetAttitude($lB, $lA);

        if ($relAB === 'f' && $relBA === 'f') {
            return 5.0;
        }
        if (($relAB === 'f' && $relBA === 'n') || ($relAB === 'n' && $relBA === 'f')) {
            return 4.0;
        }
        if ($relAB === 'n' && $relBA === 'n') {
            return 3.0;
        }
        if (($relAB === 'f' && $relBA === 'e') || ($relAB === 'e' && $relBA === 'f')) {
            return 1.0;
        }
        if (($relAB === 'n' && $relBA === 'e') || ($relAB === 'e' && $relBA === 'n')) {
            return 0.5;
        }

        return 0.0;
    }

    private function planetAttitude(string $from, string $to): string
    {
        if (in_array($to, self::PLANET_REL[$from]['f'], true)) {
            return 'f';
        }
        if (in_array($to, self::PLANET_REL[$from]['n'], true)) {
            return 'n';
        }

        return 'e';
    }

    private function getGanaScore(int $aNak, int $bNak): float
    {
        $gA = self::NAK_GANA[$aNak];
        $gB = self::NAK_GANA[$bNak];

        if ($gA === $gB) {
            return 6.0;
        }
        if (($gA === 0 && $gB === 1) || ($gA === 1 && $gB === 0)) {
            return 5.5;
        }
        if (($gA === 0 && $gB === 2) || ($gA === 2 && $gB === 0)) {
            return 1.0;
        }

        return 0.0;
    }

    private function getBhakootScore(int $rA, int $rB, float $maitriScore): float
    {
        $diff = (($rB - $rA + 12) % 12) + 1;
        // 2/12, 5/9, 6/8 배치는 기본 0점 (단, 지배 행성이 우호적이면 구제됨)
        if (in_array($diff, [2, 12, 5, 9, 6, 8], true)) {
            return $maitriScore >= 4.0 ? 7.0 : 0.0;
        }

        return 7.0;
    }

    private function checkManglik(array $chart): array
    {
        $mars = $chart['planets']['mars'];
        $moonSign = $chart['planets']['moon']['d1_sign'];
        $venusSign = $chart['planets']['venus']['d1_sign'];

        $marsHouseLagna = $mars['house'];
        $marsHouseMoon = (($mars['d1_sign'] - $moonSign + 12) % 12) + 1;
        $marsHouseVenus = (($mars['d1_sign'] - $venusSign + 12) % 12) + 1;

        $manglikHouses = [1, 2, 4, 7, 8, 12];
        $isManglik = in_array($marsHouseLagna, $manglikHouses, true) || in_array($marsHouseMoon, $manglikHouses, true);

        return [
            'is_manglik' => $isManglik,
            'mars_house_lagna' => $marsHouseLagna,
            'mars_house_moon' => $marsHouseMoon,
            'mars_house_venus' => $marsHouseVenus,
            'level' => in_array($marsHouseLagna, [7, 8], true) ? '강함' : ($isManglik ? '보통' : '없음'),
        ];
    }

    private function evaluateManglikPair(array $mA, array $mB): array
    {
        if (! $mA['is_manglik'] && ! $mB['is_manglik']) {
            return ['status' => 'safe', 'label' => '안정 (두 분 모두 망갈릭 도샤 없음)'];
        }
        if ($mA['is_manglik'] && $mB['is_manglik']) {
            return ['status' => 'cancelled', 'label' => '상호 상쇄 (두 분 모두 화성 기운이 있어 균형이 맞음)'];
        }

        return ['status' => 'caution', 'label' => '주의 필요 (한쪽만 망갈릭 도샤 보유 — 감정·대화 조율 권장)'];
    }
}
