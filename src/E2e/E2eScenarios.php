<?php

namespace App\E2e;

use App\Cache\AppCacheFlusher;
use App\Calculator\Calculator;
use App\Command\E2e\E2eGuard;
use App\Entity\Bet;
use App\Entity\BetAttribute;
use App\Entity\Event;
use App\Entity\Information;
use App\Entity\Message;
use App\Entity\Qualify;
use App\Entity\Race;
use App\Entity\Result;
use App\Entity\ResultAttribute;
use App\Entity\SeasonSummary;
use App\Entity\Setting;
use App\Entity\SprintQualify;
use App\Entity\User;
use App\SeasonSummary\SeasonSummaryBuilder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * E2E szenárió-állapotok. Az időpontok a futás pillanatához relatívak, mert a tippelési
 * határidőt a szerver a saját órájához méri (kivétel: a szezonváltás szenáriók tavalyi hétvégéi, fix naptári dátumon). Az eseményeket időrendben szúrjuk be, ahogy élesben
 * a naptár importja is (a kalkulátor és az admin eredmény-űrlapja is időrendre épít).
 */
class E2eScenarios
{
    public const WEEKEND_NAME = 'E2E Nagydíj';
    public const NEXT_WEEKEND_NAME = 'E2E Második Nagydíj';

    /** a "Q" sorrend: az eredmény, és e2e_user időmérő tippje */
    public const Q = ['VER', 'NOR', 'LEC', 'PIA', 'HAM', 'RUS', 'SAI', 'ALO', 'GAS', 'ALB'];
    public const Q_SWAPPED = ['NOR', 'VER', 'LEC', 'PIA', 'HAM', 'RUS', 'SAI', 'ALO', 'GAS', 'ALB'];
    public const Q_OUTSIDERS = ['TSU', 'STR', 'OCO', 'HUL', 'VER', 'NOR', 'LEC', 'PIA', 'HAM', 'RUS'];

    /** username => [időmérő tipp, futam tipp, safety car] */
    public const BETS = [
        'e2e_user' => [self::Q, self::Q, 'Nem'],
        'e2e_user2' => [self::Q_SWAPPED, self::Q, 'Igen'],
        'e2e_user3' => [self::Q_OUTSIDERS, self::Q_OUTSIDERS, 'Igen'],
    ];

    public const RACE_SAFETY_CAR = 'Igen';

    /** szezon szenárió: 4 hétvége, az első háromnak már van eredménye (időmérő Q, futam Q + SC Igen) */
    public const SEASON_NAMES = ['E2E 1. Nagydíj', 'E2E 2. Nagydíj', 'E2E 3. Nagydíj', 'E2E 4. Nagydíj'];

    /** hétvége (0-tól) => username => [időmérő tipp, futam tipp, safety car] */
    public const SEASON_BETS = [
        [
            'e2e_user' => [self::Q, self::Q, 'Nem'],
            'e2e_user2' => [self::Q_SWAPPED, self::Q, 'Igen'],
            'e2e_user3' => [self::Q_OUTSIDERS, self::Q_OUTSIDERS, 'Igen'],
        ],
        [
            'e2e_user' => [self::Q_SWAPPED, self::Q, 'Nem'],
            'e2e_user2' => [self::Q, self::Q, 'Igen'],
            'e2e_user3' => [self::Q_OUTSIDERS, self::Q_OUTSIDERS, 'Igen'],
        ],
        [
            'e2e_user' => [self::Q_SWAPPED, self::Q, 'Nem'],
            'e2e_user2' => [self::Q_OUTSIDERS, self::Q_OUTSIDERS, 'Nem'],
            'e2e_user3' => [self::Q, self::Q, 'Igen'],
        ],
    ];

    /**
     * Sprint hétvége (3 esemény: sprint, időmérő, futam). A sprint tipp p1–p8, pontos hely 1 pont, rossz hely 0
     * (src/Rule/RuleType/SprintQualify.php). Az időmérő és a futam tippje és eredménye ugyanaz, mint a BETS-ben.
     */
    public const SPRINT_RESULT = ['NOR', 'VER', 'LEC', 'PIA', 'HAM', 'RUS', 'SAI', 'ALO'];

    /** a sprint eredményének javítása: e2e_user tippje volt a helyes */
    public const SPRINT_FIXED_RESULT = ['LEC', 'PIA', 'VER', 'NOR', 'HAM', 'RUS', 'SAI', 'ALO'];

    /** username => sprint tipp */
    public const SPRINT_BETS = [
        'e2e_user' => self::SPRINT_FIXED_RESULT,
        'e2e_user2' => self::SPRINT_RESULT,
        'e2e_user3' => ['TSU', 'STR', 'OCO', 'HUL', 'VER', 'NOR', 'LEC', 'PIA'],
    ];

    /** holtverseny: e2e_user2 ugyanazt tippeli, mint e2e_user (mindketten 70), e2e_user3 15 */
    public const TIE_BETS = [
        'e2e_user' => [self::Q, self::Q, 'Nem'],
        'e2e_user2' => [self::Q, self::Q, 'Nem'],
        'e2e_user3' => [self::Q_OUTSIDERS, self::Q_OUTSIDERS, 'Igen'],
    ];

    /** akik a "mások tippjei" szenáriókban már leadták az időmérő tippjüket (e2e_user még nem) */
    public const OTHERS_QUALIFY_BETS = [
        'e2e_user2' => self::Q_SWAPPED,
        'e2e_user3' => self::Q_OUTSIDERS,
    ];

    public const NAMES = [
        'open-weekend', 'deadline-passed', 'about-to-close', 'bets-placed', 'results-entered',
        'others-bet', 'others-bet-closed', 'race-closer', 'recent-weekend', 'finished-weekend',
        'sprint-open-weekend', 'sprint-results-entered', 'season', 'sprint-season', 'results-without-user3',
        'results-tie', 'previous-season', 'previous-season-no-archive', 'previous-season-moved', 'current-season',
        'season-archives', 'season-unfinished', 'many-messages', ...E2eFeed::NAMES,
    ];

    /** many-messages: ennyi üzenet van a falon – több, mint amennyit a fal mutat (Message::getMessages(): 100) */
    public const MANY_MESSAGES = 105;

    /**
     * season-archives: mentett összesítők a tavalyi (élő) év (Y) előtti évekre. Y-2: minden blokk (holtverseny a
     * main-ben és a futamok legjobbjainál), Y-3: csak a pontverseny, Y-4: ismeretlen (2-es) sémaverzió.
     * Az évet ("year") a seed teszi bele. Az elvárt értékek a season_summary.feature-ben.
     */
    public const ARCHIVE_FULL = [
        'schemaVersion' => 1,
        'standings' => [
            ['key' => 'main', 'rows' => [
                ['place' => 1, 'name' => 'Archív Anna', 'points' => 300, 'trophies' => ['gold' => 2, 'silver' => 0, 'bronze' => 1]],
                ['place' => 2, 'name' => 'Árvíztűrő Ödön', 'points' => 280, 'trophies' => ['gold' => 1, 'silver' => 1, 'bronze' => 0]],
                ['place' => 3, 'name' => 'Archív Béla', 'points' => 280, 'trophies' => ['gold' => 0, 'silver' => 1, 'bronze' => 1]],
            ]],
            ['key' => 'alternative', 'rows' => [
                ['place' => 1, 'name' => 'Árvíztűrő Ödön', 'points' => 150, 'trophies' => null],
                ['place' => 2, 'name' => 'Archív Anna', 'points' => 140, 'trophies' => null],
            ]],
        ],
        'trophies' => [
            'values' => ['gold' => 25, 'silver' => 18, 'bronze' => 15],
            // Bronz Bence: sok egyforma kupa (mobilon a fajta sora tördel), Kupátlan Kató: kupa nélkül (üres cella)
            'rows' => [
                ['name' => 'Bronz Bence', 'gold' => 0, 'silver' => 0, 'bronze' => 12, 'points' => 180],
                ['name' => 'Archív Anna', 'gold' => 2, 'silver' => 0, 'bronze' => 1, 'points' => 65],
                ['name' => 'Árvíztűrő Ödön', 'gold' => 1, 'silver' => 1, 'bronze' => 0, 'points' => 43],
                ['name' => 'Archív Béla', 'gold' => 0, 'silver' => 1, 'bronze' => 1, 'points' => 33],
                ['name' => 'Kupátlan Kató', 'gold' => 0, 'silver' => 0, 'bronze' => 0, 'points' => 0],
            ],
        ],
        'bestOf' => [
            ['key' => 'qualify', 'rows' => [['names' => ['Archív Anna'], 'points' => 40]]],
            ['key' => 'race', 'rows' => [
                ['names' => ['Archív Anna', 'Archív Béla'], 'points' => 22],
                ['names' => ['Árvíztűrő Ödön'], 'points' => 19],
            ]],
            ['key' => 'weekend', 'rows' => [['names' => ['Árvíztűrő Ödön'], 'points' => 15]]],
        ],
    ];

    public const ARCHIVE_MAIN_ONLY = [
        'schemaVersion' => 1,
        'standings' => [['key' => 'main', 'rows' => [
            ['place' => 1, 'name' => 'Régi Rozi', 'points' => 204, 'trophies' => null],
            ['place' => 2, 'name' => 'Régi Rudi', 'points' => 190, 'trophies' => null],
        ]]],
        'trophies' => null,
        'bestOf' => [],
    ];

    public const ARCHIVE_FUTURE_SCHEMA = [
        'schemaVersion' => 2,
        'standings' => [['key' => 'main', 'rows' => [['place' => 1, 'name' => 'Jövő Jenő', 'points' => 99, 'trophies' => null]]]],
        'trophies' => null,
        'bestOf' => [],
    ];

    /** season-archives: Y-5-re csak egy régi Információ-bejegyzés van (nem ad fület) */
    public const ARCHIVE_INFORMATION_ONLY_CONTENT = '<p>E2E csak Információ</p>';

    /** az üzenőfal-üzenet és a beállítás, amelynek a szezonváltás után is meg kell maradnia */
    public const KEPT_MESSAGE = 'E2E üzenet, ami megmarad';
    public const KEPT_SETTING_KEY = 'e2eKey';
    public const KEPT_SETTING_VALUE = 'e2eValue';

    private EntityManagerInterface $em;
    private Calculator $calculator;
    private string $kernelEnv;
    private E2eFeed $feed;

    public function __construct(
        EntityManagerInterface $em,
        Calculator $calculator,
        string $kernelEnv,
        E2eFeed $feed,
        private readonly SeasonSummaryBuilder $summaryBuilder,
        private readonly AppCacheFlusher $cacheFlusher,
    ) {
        $this->em = $em;
        $this->calculator = $calculator;
        $this->kernelEnv = $kernelEnv;
        $this->feed = $feed;
    }

    /**
     * Felépíti a szenáriót egy frissen resetelt adatbázison.
     *
     * year: a szerver (PHP) szerinti mostani év; a böngésző/host időzónája szilveszterkor mást adhatna
     *
     * @return array{serverNow: int, year: int, events: array<string, array{id: int, deadline: int, time: string}>, results?: array<string, int>}
     */
    public function build(string $name, int $deadlineIn): array
    {
        E2eGuard::assertE2e($this->kernelEnv);
        E2eGuard::assertE2eDatabase($this->em->getConnection()->getParams()['dbname'] ?? null);

        if (!in_array($name, self::NAMES, true)) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown scenario "%s". Valid: %s',
                $name,
                implode(', ', self::NAMES)
            ));
        }

        $now = new \DateTimeImmutable();

        if ($name === 'season' || $name === 'sprint-season') {
            return $this->buildSeason($now, $name === 'sprint-season');
        }

        if (in_array($name, ['previous-season', 'previous-season-no-archive', 'previous-season-moved', 'current-season', 'season-archives', 'season-unfinished'], true)) {
            return $this->buildSeasonReset($now, $name);
        }

        // hírgyűjtés (/cron/collect_feeds) egy nyitott hétvégén; a feed és a WordPress API fájlból jön (E2eFeed)
        if (in_array($name, E2eFeed::NAMES, true)) {
            $info = $this->build('open-weekend', $deadlineIn);
            $this->feed->build($name, $now);

            return $info;
        }

        // nyitott hétvége, és több üzenet, mint amennyit az üzenőfal mutat (az élő frissítés kiinduló számához)
        if ($name === 'many-messages') {
            $info = $this->build('open-weekend', $deadlineIn);
            $start = $now->modify(sprintf('-%d minutes', self::MANY_MESSAGES));
            for ($i = 1; $i <= self::MANY_MESSAGES; $i++) {
                $message = new Message();
                $message->setUser($this->user('e2e_user2'));
                $message->setContent('E2E régi üzenet ' . $i);
                $message->setDateTime(\DateTime::createFromImmutable($start->modify(sprintf('+%d minutes', $i))));
                $this->em->persist($message);
            }
            $this->em->flush();

            return $info;
        }

        switch ($name) {
            case 'open-weekend':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('+2 hours')),
                    'race' => $this->event(new Race(), 1, $now->modify('+1 day')),
                ];
                break;
            case 'sprint-open-weekend':
                $events = [
                    'sprint_qualify' => $this->event(new SprintQualify(), 1, $now->modify('+1 hour')),
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('+3 hours')),
                    'race' => $this->event(new Race(), 1, $now->modify('+1 day')),
                ];
                break;
            case 'deadline-passed':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-1 hour')),
                    'race' => $this->event(new Race(), 1, $now->modify('+1 day')),
                ];
                break;
            case 'about-to-close':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify(sprintf('+%d seconds', $deadlineIn))),
                    'race' => $this->event(new Race(), 1, $now->modify('+1 day')),
                ];
                break;
            case 'others-bet':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('+2 hours')),
                    'race' => $this->event(new Race(), 1, $now->modify('+1 day')),
                ];
                break;
            case 'others-bet-closed':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-1 hour')),
                    'race' => $this->event(new Race(), 1, $now->modify('+1 day')),
                ];
                break;
            case 'race-closer':
                // vasárnap délelőtt: a szombati időmérő 20 órája volt, a futam 2 óra múlva
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-20 hours')),
                    'race' => $this->event(new Race(), 1, $now->modify('+2 hours')),
                ];
                break;
            case 'recent-weekend':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-2 days -1 hour')),
                    'race' => $this->event(new Race(), 1, $now->modify('-2 days')),
                ];
                break;
            case 'finished-weekend':
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-4 days -1 hour')),
                    'race' => $this->event(new Race(), 1, $now->modify('-4 days')),
                ];
                break;
            case 'sprint-results-entered':
                $events = [
                    'sprint_qualify' => $this->event(new SprintQualify(), 1, $now->modify('-3 hours')),
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-2 hours')),
                    'race' => $this->event(new Race(), 1, $now->modify('-1 hour')),
                ];
                break;
            default: // bets-placed, results-entered, results-without-user3, results-tie
                $events = [
                    'qualify' => $this->event(new Qualify(), 1, $now->modify('-2 hours')),
                    'race' => $this->event(new Race(), 1, $now->modify('-1 hour')),
                ];
        }

        // 2. hétvége: a valóságoshoz hasonló naptár; az 1. hétvége után kerül be (id-sorrend!)
        $this->event(new Qualify(), 2, $now->modify('+7 days'), self::NEXT_WEEKEND_NAME);
        $this->event(new Race(), 2, $now->modify('+8 days'), self::NEXT_WEEKEND_NAME);
        $this->em->flush();

        $info = [
            'serverNow' => $now->getTimestamp(),
            'year' => (int) $now->format('Y'),
            'events' => $this->eventInfo($events),
        ];

        if (in_array($name, ['bets-placed', 'results-entered', 'recent-weekend', 'finished-weekend'], true)) {
            $this->placeBets($events['qualify'], $events['race']);
        }

        if ($name === 'sprint-results-entered') {
            foreach (self::SPRINT_BETS as $username => $tip) {
                $this->bet($this->user($username), $events['sprint_qualify'], $tip);
            }
            $this->placeBets($events['qualify'], $events['race']);

            // időrendben, eseményenként számolva, ahogy az admin rögzítené
            $info['results'] = ['sprint_qualify' => $this->result($events['sprint_qualify'], self::SPRINT_RESULT)->getId()];
            $this->calculator->calculate();
            $info['results']['qualify'] = $this->result($events['qualify'], self::Q)->getId();
            $this->calculator->calculate();
            $info['results']['race'] = $this->result($events['race'], self::Q, self::RACE_SAFETY_CAR)->getId();
            $this->calculator->calculate();
        }

        if ($name === 'others-bet' || $name === 'others-bet-closed') {
            foreach (self::OTHERS_QUALIFY_BETS as $username => $tip) {
                $this->bet($this->user($username), $events['qualify'], $tip);
            }
            $this->em->flush();
        }

        if ($name === 'results-without-user3') {
            // e2e_user3 nem tippelt: a hétvégén 0 pontos
            $this->placeBets($events['qualify'], $events['race'], ['e2e_user', 'e2e_user2']);
        }

        if ($name === 'results-tie') {
            $this->placeBets($events['qualify'], $events['race'], null, self::TIE_BETS);
        }

        if (in_array($name, ['results-entered', 'recent-weekend', 'finished-weekend', 'results-without-user3', 'results-tie'], true)) {
            $info['results'] = [
                'qualify' => $this->result($events['qualify'], self::Q)->getId(),
                'race' => $this->result($events['race'], self::Q, self::RACE_SAFETY_CAR)->getId(),
            ];
            $this->calculator->calculate();
        }

        return $info;
    }

    /**
     * Szezon közben: 3 lezajlott hétvége (3, 2 és 1 hete) eredménnyel, a 4. jövő héten.
     * Az eredményeket hétvégénként, időrendben számoljuk, ahogy élesben az admin rögzítené.
     * $sprintFirst: az 1. hétvége sprintes (sprint + időmérő + futam), a sprint tippek és eredmény
     * mint a sprint-results-entered szenárióban (SPRINT_BETS, SPRINT_RESULT).
     */
    private function buildSeason(\DateTimeImmutable $now, bool $sprintFirst = false): array
    {
        $events = [];
        foreach (self::SEASON_NAMES as $i => $weekendName) {
            $weekend = $i + 1;
            // 21, 14 és 7 napja, a 4. hétvége 7 nap múlva
            $daysAgo = $weekend <= 3 ? (4 - $weekend) * 7 : -7;
            $raceAt = $now->modify(sprintf('%+d days', -$daysAgo));
            if ($sprintFirst && $weekend === 1) {
                $events['w1_sprint_qualify'] = $this->event(new SprintQualify(), $weekend, $raceAt->modify('-1 day -4 hours'), $weekendName);
            }
            $events['w' . $weekend . '_qualify'] = $this->event(new Qualify(), $weekend, $raceAt->modify('-1 day'), $weekendName);
            $events['w' . $weekend . '_race'] = $this->event(new Race(), $weekend, $raceAt, $weekendName);
        }
        $this->em->flush();

        $info = ['serverNow' => $now->getTimestamp(), 'year' => (int) $now->format('Y'), 'events' => $this->eventInfo($events), 'results' => []];

        foreach (self::SEASON_BETS as $i => $bets) {
            $w = 'w' . ($i + 1);
            $sprint = $events[$w . '_sprint_qualify'] ?? null;
            foreach ($bets as $username => [$qualifyTip, $raceTip, $safetyCar]) {
                $user = $this->user($username);
                if ($sprint) {
                    $this->bet($user, $sprint, self::SPRINT_BETS[$username]);
                }
                $this->bet($user, $events[$w . '_qualify'], $qualifyTip);
                $this->bet($user, $events[$w . '_race'], $raceTip, $safetyCar);
            }
            $this->em->flush();

            if ($sprint) {
                $info['results'][$w . '_sprint_qualify'] = $this->result($sprint, self::SPRINT_RESULT)->getId();
                $this->calculator->calculate();
            }

            $info['results'][$w . '_qualify'] = $this->result($events[$w . '_qualify'], self::Q)->getId();
            $this->calculator->calculate();
            $info['results'][$w . '_race'] = $this->result($events[$w . '_race'], self::Q, self::RACE_SAFETY_CAR)->getId();
            $this->calculator->calculate();
        }

        return $info;
    }

    /**
     * Szezonváltás szenáriók. previous-season*: tavalyi (Y = idei év - 1) 2 lezajlott hétvége fix naptári
     * dátummal, tippekkel, eredménnyel és számolt pontokkal; a 3. hétvége jövő héten. Plusz a régi
     * archív Információ (slug = Y), egy üzenőfal-üzenet és egy beállítás. A previous-season és a -moved Y mentett
     * összesítőjével (a builderből, source = live); a no-archive, a season-archives és a season-unfinished nélküle.
     * previous-season-moved: a 2. hétvége futama már a közeljövőbe tolva (eredménnyel).
     * current-season: az idei szezon egyetlen, éppen lezajlott hétvégéje (eredménnyel), a 3. hétvége jövő héten.
     * season-unfinished: mint a previous-season, de a 2. hétvégének (Y-07-04/05) nincs eredménye (tippek vannak).
     * season-archives: mint a previous-season, plusz mentett összesítők Y-2, Y-3, Y-4-re és egy Y-5 Információ (seedArchives).
     */
    private function buildSeasonReset(\DateTimeImmutable $now, string $name): array
    {
        $events = [];
        $results = [];

        if ($name === 'current-season') {
            // január 1. első perceiben a forgatókönyv nem futtatható (a határidők max-szal a naptári év elejére állnak)
            $yearStart = new \DateTimeImmutable($now->format('Y') . '-01-01 00:00:00');
            $weekends = [[
                '',
                self::WEEKEND_NAME,
                max($now->modify('-2 minutes'), $yearStart),
                max($now->modify('-1 minute'), $yearStart),
            ]];
        } else {
            $y = (int) $now->format('Y') - 1;
            $weekends = [
                ['', self::SEASON_NAMES[0], new \DateTimeImmutable(sprintf('%d-06-06 14:00:00', $y)), new \DateTimeImmutable(sprintf('%d-06-07 14:00:00', $y))],
                ['w2', self::SEASON_NAMES[1], new \DateTimeImmutable(sprintf('%d-07-04 14:00:00', $y)),
                    $name === 'previous-season-moved' ? $now->modify('+3 days') : new \DateTimeImmutable(sprintf('%d-07-05 14:00:00', $y))],
            ];
        }

        // az 1. hétvége kulcsai "qualify" / "race" (a meglévő tipp- és eredménylépések ezt használják), a többié "w2_qualify" stb.
        $key = static fn (string $w, string $type): string => $w === '' ? $type : $w . '_' . $type;
        foreach ($weekends as $i => [$w, $weekendName, $qualifyAt, $raceAt]) {
            $events[$key($w, 'qualify')] = $this->event(new Qualify(), $i + 1, $qualifyAt, $weekendName);
            $events[$key($w, 'race')] = $this->event(new Race(), $i + 1, $raceAt, $weekendName);
        }
        // a 3. hétvége az utolsó: az id-sorrend az időrendet követi
        $events['next_qualify'] = $this->event(new Qualify(), 3, $now->modify('+7 days'), self::NEXT_WEEKEND_NAME);
        $events['next_race'] = $this->event(new Race(), 3, $now->modify('+8 days'), self::NEXT_WEEKEND_NAME);

        foreach ($weekends as $i => [$w]) {
            foreach (self::SEASON_BETS[$i] as $username => [$qualifyTip, $raceTip, $safetyCar]) {
                $user = $this->user($username);
                $this->bet($user, $events[$key($w, 'qualify')], $qualifyTip);
                $this->bet($user, $events[$key($w, 'race')], $raceTip, $safetyCar);
            }
            $this->em->flush();

            // season-unfinished: a 2. hétvége tippekkel, de eredmény nélkül (az évad nem kész)
            if ($name === 'season-unfinished' && $w === 'w2') {
                continue;
            }

            // időrendben, eseményenként számolva, ahogy az admin rögzítené
            $results[$key($w, 'qualify')] = $this->result($events[$key($w, 'qualify')], self::Q)->getId();
            $this->calculator->calculate();
            $results[$key($w, 'race')] = $this->result($events[$key($w, 'race')], self::Q, self::RACE_SAFETY_CAR)->getId();
            $this->calculator->calculate();
        }

        if ($name !== 'current-season') {
            // a régi archív Információ (slug = Y) mindegyikben megvan: a nullázást már a mentett összesítő engedi
            $year = (string) ((int) $now->format('Y') - 1);
            $information = new Information();
            $information->setSlug($year);
            $information->setTitle($year);
            $information->setContent('<p>E2E archív ' . $year . '</p><img src="/build/images/trophy/trophy_gold.svg">');
            $information->setNews(false);
            $this->em->persist($information);

            $message = new Message();
            $message->setUser($this->user('e2e_user'));
            $message->setContent(self::KEPT_MESSAGE);
            $message->setDateTime(new \DateTime());
            $this->em->persist($message);

            $setting = new Setting();
            $setting->setKey(self::KEPT_SETTING_KEY);
            $setting->setValue(self::KEPT_SETTING_VALUE);
            $this->em->persist($setting);
            $this->em->flush();
        }

        if ($name === 'season-archives') {
            $this->seedArchives((int) $now->format('Y') - 1);
        }

        // a lezárt év mentett összesítője, ahogy az admin generálná (a nullázás feltétele)
        if (in_array($name, ['previous-season', 'previous-season-moved'], true)) {
            $this->saveLiveSummary((int) $now->format('Y') - 1);
        }

        return [
            'serverNow' => $now->getTimestamp(),
            'year' => (int) $now->format('Y'),
            'events' => $this->eventInfo($events),
            'results' => $results,
        ];
    }

    /** az élő év összesítője a builderből (source = live), friss cache-ekkel, ahogy az admin mentése */
    private function saveLiveSummary(int $year): void
    {
        $this->cacheFlusher->flushAll();
        $this->em->persist(new SeasonSummary($year, $this->summaryBuilder->build($year), SeasonSummary::SOURCE_LIVE, new \DateTimeImmutable()));
        $this->em->flush();
    }

    /** a tavalyi (élő) év (Y) előtti évek mentett összesítői, és egy csak Információval bíró év */
    private function seedArchives(int $liveYear): void
    {
        $generatedAt = new \DateTimeImmutable('2026-11-28 10:00:00');
        foreach ([2 => self::ARCHIVE_FULL, 3 => self::ARCHIVE_MAIN_ONLY, 4 => self::ARCHIVE_FUTURE_SCHEMA] as $yearsBack => $data) {
            $year = $liveYear - $yearsBack;
            $data = ['schemaVersion' => $data['schemaVersion'], 'year' => $year] + $data;
            $this->em->persist(new SeasonSummary($year, $data, SeasonSummary::SOURCE_INFORMATION, $generatedAt));
        }

        $information = new Information();
        $information->setSlug((string) ($liveYear - 5));
        $information->setTitle((string) ($liveYear - 5));
        $information->setContent(self::ARCHIVE_INFORMATION_ONLY_CONTENT);
        $information->setNews(false);
        $this->em->persist($information);
        $this->em->flush();
    }

    /** @param array<string, Event> $events */
    private function eventInfo(array $events): array
    {
        return array_map(fn (Event $event) => [
            'id' => $event->getId(),
            'deadline' => $event->getDateTime()->getTimestamp(),
            // ahogy a táblafejléc kiírja (templates/extension/result_table/_board_head.html.twig)
            'time' => $event->getDateTime()->format('M. d. H:i'),
        ], $events);
    }

    private function user(string $username): User
    {
        return $this->em->getRepository(User::class)->findOneBy(['username' => $username]);
    }

    private function event(Event $event, int $weekendOrder, \DateTimeImmutable $at, string $name = self::WEEKEND_NAME): Event
    {
        $event->setName($name);
        $event->setWeekendOrder($weekendOrder);
        $event->setDateTime(\DateTime::createFromImmutable($at));
        $this->em->persist($event);
        // azonnali flush: a Doctrine osztályonként csoportosítva szúrna be, nekünk időrendi id-k kellenek
        $this->em->flush();

        return $event;
    }

    private function placeBets(Event $qualify, Event $race, ?array $onlyUsers = null, array $bets = self::BETS): void
    {
        foreach ($bets as $username => [$qualifyTip, $raceTip, $safetyCar]) {
            if ($onlyUsers !== null && !in_array($username, $onlyUsers, true)) {
                continue;
            }
            $user = $this->user($username);
            $this->bet($user, $qualify, $qualifyTip);
            $this->bet($user, $race, $raceTip, $safetyCar);
        }
        $this->em->flush();
    }

    private function bet(User $user, Event $event, array $drivers, ?string $safetyCar = null): void
    {
        $bet = new Bet();
        $bet->setUser($user);
        $bet->setEvent($event);
        foreach ($this->attributeValues($drivers, $safetyCar) as $key => $value) {
            $attribute = new BetAttribute();
            $attribute->setKey($key);
            $attribute->setValue($value);
            $bet->addAttribute($attribute);
        }
        $this->em->persist($bet);
    }

    private function result(Event $event, array $drivers, ?string $safetyCar = null): Result
    {
        $result = new Result();
        $result->setEvent($event);
        $result->setIsCalculated(false);
        foreach ($this->attributeValues($drivers, $safetyCar) as $key => $value) {
            $attribute = new ResultAttribute();
            $attribute->setKey($key);
            $attribute->setValue($value);
            $result->addAttribute($attribute);
        }
        $this->em->persist($result);
        $this->em->flush();

        return $result;
    }

    /** @return array<string, string> p1..pN => kód, és opcionálisan sc => Igen/Nem */
    private function attributeValues(array $drivers, ?string $safetyCar): array
    {
        $values = [];
        foreach (array_values($drivers) as $i => $code) {
            $values['p' . ($i + 1)] = $code;
        }
        if ($safetyCar !== null) {
            $values['sc'] = $safetyCar;
        }

        return $values;
    }
}
