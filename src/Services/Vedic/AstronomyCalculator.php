<?php

namespace Pondol\Fortune\Services\Vedic;

use Carbon\Carbon;

/**
 * 순수 PHP 기반 베딕/서양 점성술 천문 계산 엔진
 * - Paul Schlyter / Jean Meeus 알고리즘 기반 (행성/달 섭동 포함, ~1~2분각 정밀도)
 * - 외부 바이너리(swetest) / 라이선스(AGPL) 의존성 ZERO
 */
class AstronomyCalculator
{
    /**
     * 한국 주요 도시 기본 좌표 (위도, 경도)
     */
    public const KOREA_CITIES = [
        'seoul' => ['name' => '서울', 'lat' => 37.5665, 'lon' => 126.9780],
        'busan' => ['name' => '부산', 'lat' => 35.1796, 'lon' => 129.0756],
        'daegu' => ['name' => '대구', 'lat' => 35.8714, 'lon' => 128.6014],
        'incheon' => ['name' => '인천', 'lat' => 37.4563, 'lon' => 126.7052],
        'gwangju' => ['name' => '광주', 'lat' => 35.1595, 'lon' => 126.8526],
        'daejeon' => ['name' => '대전', 'lat' => 36.3504, 'lon' => 127.3845],
        'ulsan' => ['name' => '울산', 'lat' => 35.5384, 'lon' => 129.3114],
        'jeju' => ['name' => '제주', 'lat' => 33.4996, 'lon' => 126.5312],
    ];

    /**
     * 출생일시와 좌표로 전체 천체 위치(항성황도 & 회귀황도)를 계산합니다.
     *
     * @param  string  $dateTime  'YYYY-MM-DD HH:MM' (현지 시각)
     * @param  float  $lat  위도 (기본 서울)
     * @param  float  $lon  경도 (기본 서울)
     * @param  string  $timezone  타임존 (기본 Asia/Seoul)
     */
    public function calculate(
        string $dateTime,
        float $lat = 37.5665,
        float $lon = 126.9780,
        string $timezone = 'Asia/Seoul'
    ): array {
        $utc = Carbon::parse($dateTime, $timezone)->utc();

        // 1. Julian Day (UT 기준) & Delta T 보정 (TT 기준)
        $jdUt = $this->toJulianDay($utc);
        $deltaT = $this->estimateDeltaT($utc->year + ($utc->month - 0.5) / 12.0);
        $jdTt = $jdUt + ($deltaT / 86400.0);

        // Schlyter day number (d = 0.0 at 2000 Jan 0.0 = JD 2451543.5)
        $d = $jdTt - 2451543.5;

        // 2. 라히리 아야남샤 (Chitrapaksha) 계산
        $ayanamsa = $this->getLahiriAyanamsa($jdTt);

        // 3. 라그나(Ascendant, 상승궁) 계산 (지구의 자전이므로 반드시 UT 기준!)
        $tropicalAsc = $this->calculateAscendant($jdUt, $lat, $lon);
        $siderealAsc = $this->norm360($tropicalAsc - $ayanamsa);

        // 4. 9개 행성(나바그라하) 위치 및 역행 여부 계산
        $rawNow = $this->computeAllBodies($d);
        $rawNext = $this->computeAllBodies($d + 0.05); // 1.2시간 후 위치로 속도/역행 판별

        $planets = [];
        foreach ($rawNow as $key => $tropicalLon) {
            $nextLon = $rawNext[$key];
            $speedDegPerDay = $this->normSigned($nextLon - $tropicalLon) / 0.05;
            $siderealLon = $this->norm360($tropicalLon - $ayanamsa);

            $planets[$key] = [
                'key' => $key,
                'tropical_lon' => round($tropicalLon, 4),
                'sidereal_lon' => round($siderealLon, 4),
                'speed' => round($speedDegPerDay, 4),
                'is_retrograde' => $speedDegPerDay < 0,
            ];
        }

        return [
            'utc_datetime' => $utc->format('Y-m-d H:i:s'),
            'jd_ut' => $jdUt,
            'ayanamsa' => round($ayanamsa, 4),
            'ayanamsa_dms' => $this->toDms($ayanamsa),
            'ascendant' => [
                'tropical_lon' => round($tropicalAsc, 4),
                'sidereal_lon' => round($siderealAsc, 4),
            ],
            'planets' => $planets,
        ];
    }

    /**
     * 특정 시점(d)의 9개 행성 회귀황도 경도 계산
     */
    private function computeAllBodies(float $d): array
    {
        // 태양 & 지구 기준 벡터
        $sun = $this->computeSun($d);
        $lonsun = $sun['lon'];
        $xs = $sun['r'] * cos(deg2rad($lonsun));
        $ys = $sun['r'] * sin(deg2rad($lonsun));

        // 달 & 라후(평균 교점)
        $moon = $this->computeMoon($d, $sun['Ls'], $sun['Ms']);

        // 목성·토성 섭동 계산용 평균 근점이각 미리 추출
        $mj = $this->norm360(19.8950 + 0.0830853001 * $d);
        $msat = $this->norm360(316.9670 + 0.0334442282 * $d);

        return [
            'sun' => $lonsun,
            'moon' => $moon['lon'],
            'mars' => $this->computePlanet('mars', $d, $xs, $ys, $mj, $msat),
            'mercury' => $this->computePlanet('mercury', $d, $xs, $ys, $mj, $msat),
            'jupiter' => $this->computePlanet('jupiter', $d, $xs, $ys, $mj, $msat),
            'venus' => $this->computePlanet('venus', $d, $xs, $ys, $mj, $msat),
            'saturn' => $this->computePlanet('saturn', $d, $xs, $ys, $mj, $msat),
            'rahu' => $moon['rahu'],
            'ketu' => $this->norm360($moon['rahu'] + 180.0),
        ];
    }

    /**
     * 태양 계산
     */
    private function computeSun(float $d): array
    {
        $w = $this->norm360(282.9404 + 4.70935e-5 * $d);
        $e = 0.016709 - 1.151e-9 * $d;
        $M = $this->norm360(356.0470 + 0.9856002585 * $d);

        $E = $this->solveKepler($M, $e);
        $xv = cos(deg2rad($E)) - $e;
        $yv = sqrt(1.0 - $e * $e) * sin(deg2rad($E));

        $v = rad2deg(atan2($yv, $xv));
        $r = sqrt($xv * $xv + $yv * $yv);
        $lonsun = $this->norm360($v + $w);
        $Ls = $this->norm360($M + $w);

        return ['lon' => $lonsun, 'r' => $r, 'Ls' => $Ls, 'Ms' => $M];
    }

    /**
     * 달 및 라후(Mean Node) 계산 (12대 섭동 보정 포함)
     */
    private function computeMoon(float $d, float $Ls, float $Ms): array
    {
        $N = $this->norm360(125.1228 - 0.0529538083 * $d); // Mean Ascending Node (Rahu)
        $i = 5.1454;
        $w = $this->norm360(318.0634 + 0.1643573223 * $d);
        $a = 60.2666;
        $e = 0.054900;
        $Mm = $this->norm360(115.3654 + 13.0649929509 * $d);

        $E = $this->solveKepler($Mm, $e);
        $xv = $a * (cos(deg2rad($E)) - $e);
        $yv = $a * sqrt(1.0 - $e * $e) * sin(deg2rad($E));

        $v = rad2deg(atan2($yv, $xv));
        $r = sqrt($xv * $xv + $yv * $yv);

        $vw = deg2rad($v + $w);
        $Nrad = deg2rad($N);
        $irad = deg2rad($i);

        $xh = $r * (cos($Nrad) * cos($vw) - sin($Nrad) * sin($vw) * cos($irad));
        $yh = $r * (sin($Nrad) * cos($vw) + cos($Nrad) * sin($vw) * cos($irad));

        $lon = $this->norm360(rad2deg(atan2($yh, $xh)));

        // 주요 섭동항 적용 (1~2분각 정밀도 확보)
        $Lm = $this->norm360($N + $w + $Mm);
        $D = deg2rad($this->norm360($Lm - $Ls));
        $F = deg2rad($this->norm360($Lm - $N));
        $MmR = deg2rad($Mm);
        $MsR = deg2rad($Ms);

        $pertLon = -1.274 * sin($MmR - 2 * $D)
            + 0.658 * sin(2 * $D)
            - 0.186 * sin($MsR)
            - 0.059 * sin(2 * $MmR - 2 * $D)
            - 0.057 * sin($MmR - 2 * $D + $MsR)
            + 0.053 * sin($MmR + 2 * $D)
            + 0.046 * sin(2 * $D - $MsR)
            + 0.041 * sin($MmR - $MsR)
            - 0.035 * sin($D)
            - 0.031 * sin($MmR + $MsR)
            - 0.015 * sin(2 * $F - 2 * $D)
            + 0.011 * sin($MmR - 4 * $D);

        return [
            'lon' => $this->norm360($lon + $pertLon),
            'rahu' => $N,
        ];
    }

    /**
     * 수성, 금성, 화성, 목성, 토성 지심 황경 계산
     */
    private function computePlanet(string $name, float $d, float $xs, float $ys, float $mj, float $msat): float
    {
        $el = match ($name) {
            'mercury' => [
                'N' => 48.3313 + 3.24587e-5 * $d,
                'i' => 7.0047 + 5.00e-8 * $d,
                'w' => 29.1241 + 1.01444e-5 * $d,
                'a' => 0.387098,
                'e' => 0.205635 + 5.59e-10 * $d,
                'M' => 168.6562 + 4.0923344368 * $d,
            ],
            'venus' => [
                'N' => 76.6799 + 2.46590e-5 * $d,
                'i' => 3.3946 + 2.75e-8 * $d,
                'w' => 54.8910 + 1.38374e-5 * $d,
                'a' => 0.723330,
                'e' => 0.006773 - 1.302e-9 * $d,
                'M' => 48.0052 + 1.6021302244 * $d,
            ],
            'mars' => [
                'N' => 49.5574 + 2.11081e-5 * $d,
                'i' => 1.8497 - 1.78e-8 * $d,
                'w' => 286.5016 + 2.92961e-5 * $d,
                'a' => 1.523688,
                'e' => 0.093405 + 2.516e-9 * $d,
                'M' => 18.6021 + 0.5240207766 * $d,
            ],
            'jupiter' => [
                'N' => 100.4542 + 2.76854e-5 * $d,
                'i' => 1.3030 - 1.557e-7 * $d,
                'w' => 273.8777 + 1.64505e-5 * $d,
                'a' => 5.20256,
                'e' => 0.048498 + 4.469e-9 * $d,
                'M' => 19.8950 + 0.0830853001 * $d,
            ],
            'saturn' => [
                'N' => 113.6634 + 2.38980e-5 * $d,
                'i' => 2.4886 - 1.081e-7 * $d,
                'w' => 339.3939 + 2.97661e-5 * $d,
                'a' => 9.55475,
                'e' => 0.055546 - 9.499e-9 * $d,
                'M' => 316.9670 + 0.0334442282 * $d,
            ],
        };

        $N = $this->norm360($el['N']);
        $w = $this->norm360($el['w']);
        $M = $this->norm360($el['M']);
        $e = $el['e'];
        $a = $el['a'];

        $E = $this->solveKepler($M, $e);
        $xv = $a * (cos(deg2rad($E)) - $e);
        $yv = $a * sqrt(1.0 - $e * $e) * sin(deg2rad($E));

        $v = rad2deg(atan2($yv, $xv));
        $r = sqrt($xv * $xv + $yv * $yv);

        $vw = deg2rad($v + $w);
        $Nrad = deg2rad($N);
        $irad = deg2rad($el['i']);

        $xh = $r * (cos($Nrad) * cos($vw) - sin($Nrad) * sin($vw) * cos($irad));
        $yh = $r * (sin($Nrad) * cos($vw) + cos($Nrad) * sin($vw) * cos($irad));
        $zh = $r * (sin($vw) * sin($irad));

        // 목성·토성 상호 섭동 보정
        if ($name === 'jupiter' || $name === 'saturn') {
            $lonecl = rad2deg(atan2($yh, $xh));
            $latecl = rad2deg(atan2($zh, sqrt($xh * $xh + $yh * $yh)));

            if ($name === 'jupiter') {
                $lonecl += -0.332 * sin(deg2rad(2 * $mj - 5 * $msat - 67.6))
                    - 0.056 * sin(deg2rad(2 * $mj - 2 * $msat + 21.0))
                    + 0.042 * sin(deg2rad(3 * $mj - 5 * $msat + 21.0))
                    - 0.036 * sin(deg2rad($mj - 2 * $msat))
                    + 0.022 * cos(deg2rad($mj - $msat))
                    + 0.023 * sin(deg2rad(2 * $mj - 3 * $msat + 52.0))
                    - 0.016 * sin(deg2rad($mj - 5 * $msat - 69.0));
            } else {
                $lonecl += +0.812 * sin(deg2rad(2 * $mj - 5 * $msat - 67.6))
                    - 0.229 * cos(deg2rad(2 * $mj - 4 * $msat - 2.0))
                    + 0.119 * sin(deg2rad($mj - 2 * $msat - 3.0))
                    + 0.046 * sin(deg2rad(2 * $mj - 6 * $msat - 69.0))
                    + 0.014 * sin(deg2rad($mj - 3 * $msat + 32.0));
            }

            $xh = $r * cos(deg2rad($lonecl)) * cos(deg2rad($latecl));
            $yh = $r * sin(deg2rad($lonecl)) * cos(deg2rad($latecl));
        }

        // 태양 중심 좌표 -> 지구 중심(지심) 좌표 변환
        $xg = $xh + $xs;
        $yg = $yh + $ys;

        return $this->norm360(rad2deg(atan2($yg, $xg)));
    }

    /**
     * 케플러 방정식 M = E - e*sin(E) 수치해석 (Newton-Raphson)
     */
    private function solveKepler(float $Mdeg, float $e): float
    {
        $M = deg2rad($Mdeg);
        $E = $M + $e * sin($M) * (1.0 + $e * cos($M));

        for ($iter = 0; $iter < 6; $iter++) {
            $delta = ($E - $e * sin($E) - $M) / (1.0 - $e * cos($E));
            $E -= $delta;
            if (abs($delta) < 1e-9) {
                break;
            }
        }

        return rad2deg($E);
    }

    /**
     * 라그나(Ascendant, 상승궁) 황경 계산
     */
    private function calculateAscendant(float $jdUt, float $lat, float $lon): float
    {
        $T = ($jdUt - 2451545.0) / 36525.0;

        // Greenwich Mean Sidereal Time (degrees) - IAU 1982
        $gmst = 280.46061837
            + 360.98564736629 * ($jdUt - 2451545.0)
            + 0.000387933 * $T * $T
            - ($T * $T * $T) / 38710000.0;

        // Local Sidereal Time (RAMC) in degrees
        $ramc = deg2rad($this->norm360($gmst + $lon));

        // Mean Obliquity of the Ecliptic (IAU 1980)
        $epsDeg = 23.4392911 - (46.8150 * $T + 0.00059 * $T * $T - 0.001813 * $T * $T * $T) / 3600.0;
        $eps = deg2rad($epsDeg);
        $phi = deg2rad($lat);

        $y = cos($ramc);
        $x = -(sin($ramc) * cos($eps) + tan($phi) * sin($eps));

        return $this->norm360(rad2deg(atan2($y, $x)));
    }

    /**
     * 라히리 아야남샤 (Chitrapaksha) - IAU 세차율 기준
     */
    public function getLahiriAyanamsa(float $jdTt): float
    {
        $T = ($jdTt - 2451545.0) / 36525.0; // J2000.0 기준 율리우스 세기

        // J2000.0 기준 Lahiri = 23° 51' 25.53" (85885.53") + 세차율
        $arcSeconds = 85885.53 + 5028.796195 * $T + 1.1054348 * $T * $T;

        return $arcSeconds / 3600.0;
    }

    /**
     * UTC Carbon -> Julian Day 변환
     */
    public function toJulianDay(Carbon $utc): float
    {
        $y = $utc->year;
        $m = $utc->month;
        $d = $utc->day + ($utc->hour + $utc->minute / 60.0 + $utc->second / 3600.0) / 24.0;

        if ($m <= 2) {
            $y -= 1;
            $m += 12;
        }

        $A = (int) floor($y / 100);
        $B = 2 - $A + (int) floor($A / 4);

        return floor(365.25 * ($y + 4716)) + floor(30.6001 * ($m + 1)) + $d + $B - 1524.5;
    }

    /**
     * Delta T (TT - UT) 근사치 (초) - 1900~2050년 정밀 보정
     */
    private function estimateDeltaT(float $decimalYear): float
    {
        $t = $decimalYear - 2000.0;
        if ($decimalYear >= 2005 && $decimalYear <= 2050) {
            return 62.92 + 0.32217 * $t + 0.005589 * $t * $t;
        }
        if ($decimalYear >= 1986 && $decimalYear < 2005) {
            return 63.86 + 0.3345 * $t - 0.060374 * $t * $t + 0.0017275 * pow($t, 3);
        }
        // 1900~1985 근사
        $u = ($decimalYear - 1900.0) / 100.0;

        return -2.79 + 122.77 * $u - 103.5 * $u * $u + 56.0 * pow($u, 3);
    }

    public function norm360(float $deg): float
    {
        $res = fmod($deg, 360.0);

        return $res < 0 ? $res + 360.0 : $res;
    }

    private function normSigned(float $deg): float
    {
        $res = $this->norm360($deg);

        return $res > 180.0 ? $res - 360.0 : $res;
    }

    public function toDms(float $deg): string
    {
        $d = (int) floor($deg);
        $mFloat = ($deg - $d) * 60.0;
        $m = (int) floor($mFloat);
        $s = (int) round(($mFloat - $m) * 60.0);
        if ($s === 60) {
            $s = 0;
            $m++;
        }
        if ($m === 60) {
            $m = 0;
            $d++;
        }

        return sprintf('%02d° %02d′ %02d″', $d, $m, $s);
    }
}
