<?php

namespace App\Services;

use App\Models\League;
use App\Models\Team;
use App\Models\Fixture;
use App\Models\FixtureEvent;
use App\Models\FixtureStatistic;
use App\Models\FixtureLineup;
use App\Models\Player;
use App\Models\Standing;
use App\Models\FixtureOdd;
use App\Models\FixturePrediction;
use Illuminate\Support\Facades\Http;

class SportMonksService
{
    protected string $token;
    protected string $baseUrl;

    public function __construct()
    {
        $this->token = config('services.sportmonks.token');
        $this->baseUrl = config('services.sportmonks.base_url');
    }

    private function request(
        string $endpoint,
        array $params = []
    )
    {
        $params['api_token'] = $this->token;

        return Http::timeout(60)
            ->get(
                $this->baseUrl.'/'.$endpoint,
                $params
            )
            ->json();
    }
    
private function getAllPages(string $endpoint, array $params = [])
    {
        $allData = [];
        $page = 1;
    
        do {
            $params['page'] = $page;
    
            $response = $this->request(
                $endpoint,
                $params
            );
    
            $allData = array_merge(
                $allData,
                $response['data'] ?? []
            );
    
            $hasMore = $response['pagination']['has_more'] ?? false;
    
            $page++;
    
        } while ($hasMore);
    
        return $allData;
    }    
    
public function syncLeagues()
{
    $leagues = $this->getAllPages('leagues');

    foreach ($leagues as $league) {

        League::updateOrCreate(
            [
                'sportmonks_id' => $league['id']
            ],
            [
                'name' => $league['name'],
                'short_code' => $league['short_code'] ?? null,
                'image_path' => $league['image_path'] ?? null,
                'active' => $league['active'] ?? true,
            ]
        );
    }

    return true;
}

public function syncTeams()
{
    $response = $this->getAllPages('teams');


    foreach ($response as $team) {

        Team::updateOrCreate(
            [
                'sportmonks_id' => $team['id']
            ],
            [
                'name'       => $team['name'],
                'short_code' => $team['short_code'] ?? null,
                'image_path' => $team['image_path'] ?? null,
            ]
        );
    }

    return true;
}

public function syncFixtures()
{
    $leagueIds = League::where('active', 1)
        ->pluck('sportmonks_id')
        ->implode(',');

    $from = now()->subDays(7)->format('Y-m-d');
    $to   = now()->addDays(30)->format('Y-m-d');

    $fixtures = $this->getAllPages(
        "fixtures/between/{$from}/{$to}",
        [
            'include' => 'participants;scores;venue',
            'filters' => "fixtureLeagues:{$leagueIds}"
        ]
    );

    foreach ($fixtures as $fixture) {

        $homeSportmonksId = null;
        $awaySportmonksId = null;

        foreach ($fixture['participants'] ?? [] as $participant) {

            if (($participant['meta']['location'] ?? '') === 'home') {
                $homeSportmonksId = $participant['id'];
            }

            if (($participant['meta']['location'] ?? '') === 'away') {
                $awaySportmonksId = $participant['id'];
            }
        }

        $league = League::where(
            'sportmonks_id',
            $fixture['league_id']
        )->first();

        $homeTeam = Team::where(
            'sportmonks_id',
            $homeSportmonksId
        )->first();

        $awayTeam = Team::where(
            'sportmonks_id',
            $awaySportmonksId
        )->first();

        if (!$league || !$homeTeam || !$awayTeam) {
            continue;
        }

        $homeScore = 0;
        $awayScore = 0;

        foreach ($fixture['scores'] ?? [] as $score) {

            if (($score['description'] ?? '') !== 'CURRENT') {
                continue;
            }

            if (($score['score']['participant'] ?? '') === 'home') {
                $homeScore = $score['score']['goals'] ?? 0;
            }

            if (($score['score']['participant'] ?? '') === 'away') {
                $awayScore = $score['score']['goals'] ?? 0;
            }
        }

        Fixture::updateOrCreate(
            [
                'sportmonks_id' => $fixture['id']
            ],
            [
                'league_id'    => $league->id,
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'season_id'    => $fixture['season_id'] ?? null,
                'state_id'     => $fixture['state_id'] ?? null,
                'starting_at'  => $fixture['starting_at'],
                'home_score'   => $homeScore,
                'away_score'   => $awayScore,
                'result_info'  => $fixture['result_info'] ?? null,
                'venue_name'      => $fixture['venue']['name'] ?? null,
                'venue_city_name' => $fixture['venue']['city_name'] ?? null,
                'venue_address'   => $fixture['venue']['address'] ?? null,
            ]
        );
    }

    return true;
}

private function getMainRefereeName(array $fixtureData): ?string
{
    $referees = $fixtureData['referees'] ?? [];

    if (empty($referees)) {
        return null;
    }

    $mainReferee = null;

    foreach ($referees as $referee) {
        if ((int) ($referee['type_id'] ?? 0) == 6) {
            $mainReferee = $referee;
            break;
        }
    }

    if (!$mainReferee) {
        $mainReferee = $referees[0] ?? null;
    }

    $refereeId = $mainReferee['referee_id'] ?? null;

    if (!$refereeId) {
        return null;
    }

    $response = $this->request("referees/{$refereeId}");

    if (empty($response['data'])) {
        return null;
    }

    $referee = $response['data'];

    return $referee['display_name']
        ?? $referee['name']
        ?? $referee['common_name']
        ?? null;
}

public function syncFixtureDetails(Fixture $fixture)
{
    $response = $this->request(
        "fixtures/{$fixture->sportmonks_id}",
        [
        'include' => 'events;lineups.player;lineups.details.type;statistics;scores;referees;metadata;weatherReport',
        'filters' => 'lineupdetailTypes:118',
]
    );

    if (empty($response['data'])) {
        return false;
    }

    $data = $response['data'];

    // Update Fixture Score
    $homeScore = $fixture->home_score ?? 0;
    $awayScore = $fixture->away_score ?? 0;

    foreach ($data['scores'] ?? [] as $score) {

        if (($score['description'] ?? '') !== 'CURRENT') {
            continue;
        }

        if (($score['score']['participant'] ?? '') === 'home') {
            $homeScore = $score['score']['goals'] ?? 0;
        }

        if (($score['score']['participant'] ?? '') === 'away') {
            $awayScore = $score['score']['goals'] ?? 0;
        }
    }

    // Referee
    $refereeName = $this->getMainRefereeName($data);

    // Attendance
    $attendance = null;

    foreach ($data['metadata'] ?? [] as $meta) {
        $typeName = strtolower(
            $meta['type']['name']
            ?? $meta['type']['developer_name']
            ?? $meta['type']['code']
            ?? ''
        );

        if (str_contains($typeName, 'attendance')) {
            $attendance = $meta['value']
                ?? $meta['data']['value']
                ?? null;

            break;
        }
    }

    // Weather
    $weatherReport = null;
    
    $weatherData = $data['weatherReport']
        ?? $data['weatherreport']
        ?? $data['weather_report']
        ?? null;
    
    if (!empty($weatherData) && is_array($weatherData)) {
    
        $temperature = $weatherData['temperature']
            ?? $weatherData['temperature_celsius']
            ?? $weatherData['temp']
            ?? null;
    
        // If temperature is array, try to get value from inside it
        if (is_array($temperature)) {
            $temperature = $temperature['day']
                ?? $temperature['current']
                ?? $temperature['value']
                ?? $temperature['celsius']
                ?? null;
        }
    
        $condition = $weatherData['description']
            ?? $weatherData['condition']
            ?? $weatherData['type']['name']
            ?? null;
    
        // If condition is array, try to get readable value
        if (is_array($condition)) {
            $condition = $condition['description']
                ?? $condition['name']
                ?? $condition['main']
                ?? $condition['value']
                ?? null;
        }
    
        $weatherReport = collect([
            $temperature ? $temperature . '°C' : null,
            is_string($condition) ? $condition : null,
        ])->filter()->implode(', ');
    }

    // Update score + match info only
    $fixture->update([
        'starting_at'    => $data['starting_at'] ?? $fixture->starting_at,
        'state_id'       => $data['state_id'] ?? $fixture->state_id,
        'season_id'      => $data['season_id'] ?? $fixture->season_id,
        'result_info'    => $data['result_info'] ?? $fixture->result_info,
        'home_score'     => $homeScore,
        'away_score'     => $awayScore,
        'referee_name'   => $refereeName ?? $fixture->referee_name,
        'attendance'     => $attendance ?? $fixture->attendance,
        'weather_report' => $weatherReport ?? $fixture->weather_report,
    ]);

    // Lineups + Players
    
    FixtureLineup::where(
        'fixture_id',
        $fixture->id
    )->delete();
    
    $processedLineupPlayers = [];
    
    foreach ($data['lineups'] ?? [] as $lineup) {
    
        $team = Team::where(
            'sportmonks_id',
            $lineup['team_id'] ?? null
        )->first();
    
        if (!$team || empty($lineup['player_id'])) {
            continue;
        }
    
        $playerData = $lineup['player'] ?? [];
        
        $player = Player::updateOrCreate(
            [
                'sportmonks_id' => $lineup['player_id']
            ],
            [
                'team_id'       => $team->id,
                'name'          => $playerData['name']
                    ?? $lineup['player_name']
                    ?? null,
                'display_name'  => $playerData['display_name']
                    ?? $lineup['player_name']
                    ?? null,
                'position_id'   => $playerData['position_id']
                    ?? $lineup['position_id']
                    ?? null,
                'image_path'    => $playerData['image_path'] ?? null,
                'date_of_birth' => $playerData['date_of_birth'] ?? null,
            ]
        );
    
        $uniqueKey = $fixture->id . '-' . $player->id;
    
        if (isset($processedLineupPlayers[$uniqueKey])) {
            continue;
        }
    
        $processedLineupPlayers[$uniqueKey] = true;
        
        $rating = null;

    foreach ($lineup['details'] ?? [] as $detail) {
        if ((int) ($detail['type_id'] ?? 0) === 118) {
            $rating = $detail['data']['value']
                ?? $detail['value']
                ?? null;
    
            break;
        }
    }
    
        FixtureLineup::updateOrCreate(
            [
                'fixture_id' => $fixture->id,
                'player_id'  => $player->id,
            ],
            [
                'team_id'       => $team->id,
                'jersey_number' => $lineup['jersey_number'] ?? null,
                'position_id'   => $lineup['position_id'] ?? null,
                'lineup_type'   => $lineup['type_id'] ?? null,
                'rating' => $rating,
                'stats'         => json_encode($lineup),
            ]
        );
    }

    // Events
    foreach ($data['events'] ?? [] as $event) {

        $team = Team::where(
            'sportmonks_id',
            $event['participant_id'] ?? null
        )->first();

        $player = null;

        if (!empty($event['player_id'])) {

            $player = Player::where(
                'sportmonks_id',
                $event['player_id']
            )->first();

            if (!$player && !empty($event['player_name'])) {

                $player = Player::updateOrCreate(
                    [
                        'sportmonks_id' => $event['player_id']
                    ],
                    [
                        'team_id'      => optional($team)->id,
                        'name'         => $event['player_name'],
                        'display_name' => $event['player_name'],
                    ]
                );
            }
        }

        FixtureEvent::updateOrCreate(
            [
                'sportmonks_event_id' => $event['id']
            ],
            [
                'fixture_id'    => $fixture->id,
                'team_id'       => optional($team)->id,
                'player_id'     => optional($player)->id,
                'minute'        => $event['minute'] ?? null,
                'event_type_id' => $event['type_id'] ?? null,
                'payload'       => json_encode($event),
            ]
        );
    }

    // Statistics
    FixtureStatistic::where(
        'fixture_id',
        $fixture->id
    )->delete();

    foreach ($data['statistics'] ?? [] as $statistic) {

        FixtureStatistic::create([
            'fixture_id'     => $fixture->id,
            'participant_id' => $statistic['participant_id'] ?? null,
            'type_id'        => $statistic['type_id'] ?? null,
            'location'       => $statistic['location'] ?? null,
            'value'          => $statistic['data']['value'] ?? null,
        ]);
    }

    return true;
}

private function extractStandingStats(array $details): array
{
    $stats = [
        'played'        => 0,
        'won'           => 0,
        'drawn'         => 0,
        'lost'          => 0,
        'goals_for'     => 0,
        'goals_against' => 0,
    ];

    foreach ($details as $detail) {

        $value = (int) ($detail['value'] ?? 0);

        $name = strtolower(
            ($detail['type']['name'] ?? '') . ' ' .
            ($detail['type']['code'] ?? '') . ' ' .
            ($detail['type']['developer_name'] ?? '')
        );

        if (
            str_contains($name, 'played') ||
            str_contains($name, 'matches played')
        ) {
            $stats['played'] = $value;
        }

        if (
            str_contains($name, 'won') ||
            str_contains($name, 'wins')
        ) {
            $stats['won'] = $value;
        }

        if (
            str_contains($name, 'draw') ||
            str_contains($name, 'drawn')
        ) {
            $stats['drawn'] = $value;
        }

        if (
            str_contains($name, 'lost') ||
            str_contains($name, 'loss')
        ) {
            $stats['lost'] = $value;
        }

        if (
            str_contains($name, 'goals for') ||
            str_contains($name, 'goals scored') ||
            str_contains($name, 'scored')
        ) {
            $stats['goals_for'] = $value;
        }

        if (
            str_contains($name, 'goals against') ||
            str_contains($name, 'conceded')
        ) {
            $stats['goals_against'] = $value;
        }
    }

    return $stats;
}

public function syncStandings()
{
    $seasonIds = Fixture::whereNotNull('season_id')
        ->select('season_id')
        ->distinct()
        ->pluck('season_id');

    if ($seasonIds->isEmpty()) {
        return false;
    }

    foreach ($seasonIds as $seasonId) {

        $response = $this->request(
            "standings/seasons/{$seasonId}",
            [
                'include' => 'participant;details'
            ]
        );

        if (empty($response['data'])) {
            continue;
        }

        foreach ($response['data'] as $standing) {

            $league = League::where(
                'sportmonks_id',
                $standing['league_id'] ?? null
            )->first();

            if (!$league) {
                continue;
            }

            $team = Team::where(
                'sportmonks_id',
                $standing['participant_id'] ?? null
            )->first();

            if (!$team && !empty($standing['participant'])) {

                $team = Team::updateOrCreate(
                    [
                        'sportmonks_id' => $standing['participant']['id']
                    ],
                    [
                        'name'       => $standing['participant']['name'] ?? null,
                        'short_code' => $standing['participant']['short_code'] ?? null,
                        'image_path' => $standing['participant']['image_path'] ?? null,
                    ]
                );
            }

            if (!$team) {
                continue;
            }

            $stats = $this->extractStandingStats(
                $standing['details'] ?? []
            );

            Standing::updateOrCreate(
                [
                    'league_id' => $league->id,
                    'team_id'   => $team->id,
                ],
                [
                    'position'      => $standing['position'] ?? 0,
                    'played'        => $stats['played'],
                    'won'           => $stats['won'],
                    'drawn'         => $stats['drawn'],
                    'lost'          => $stats['lost'],
                    'goals_for'     => $stats['goals_for'],
                    'goals_against' => $stats['goals_against'],
                    'points'        => $standing['points'] ?? 0,
                ]
            );
        }
    }

    return true;
}

private function saveOdd(Fixture $fixture, array $odd, bool $isLive = false): void
{
    $value = $odd['value'] ?? null;

    $probability = $odd['probability'] ?? null;

    if ($probability !== null) {
        $probability = (float) str_replace('%', '', $probability);
    } elseif (is_numeric($value) && (float) $value > 0) {
        $probability = round((1 / (float) $value) * 100, 2);
    }

    FixtureOdd::updateOrCreate(
        [
            'fixture_id'        => $fixture->id,
            'sportmonks_odd_id' => $odd['id'] ?? null,
            'is_live'           => $isLive,
        ],
        [
            'market_id' => $odd['market_id'] ?? null,
            'market_name' => $odd['market']['name']
                ?? $odd['market_name']
                ?? null,
            'bookmaker_id' => $odd['bookmaker_id'] ?? null,
            'bookmaker_name' => $odd['bookmaker']['name']
                ?? $odd['bookmaker_name']
                ?? null,
            'name' => $odd['name'] ?? null,
            'label' => $odd['label'] ?? $odd['name'] ?? null,
            'value' => $value,
            'probability' => $probability,
            'stopped' => (bool) ($odd['stopped'] ?? false),
            'payload' => $odd,
        ]
    );
}

public function syncFixtureOdds(Fixture $fixture): bool
{
    $isLive = $fixture->starting_at <= now();

    $endpoint = $isLive
        ? "odds/inplay/fixtures/{$fixture->sportmonks_id}"
        : "odds/pre-match/fixtures/{$fixture->sportmonks_id}";

    $odds = $this->getAllPages($endpoint, [
        'include' => 'market;bookmaker',
    ]);

    if (empty($odds)) {
        return false;
    }

    foreach ($odds as $odd) {
        $this->saveOdd($fixture, $odd, $isLive);
    }

    return true;
}

// public function syncOdds(): bool
// {
//     $fixtures = Fixture::whereBetween('starting_at', [
//             now()->subHours(3)->format('Y-m-d H:i:s'),
//             now()->addDays(7)->format('Y-m-d H:i:s'),
//         ])
//         ->orderBy('starting_at')
//         ->get();

//     foreach ($fixtures as $fixture) {
//         try {
//             $this->syncFixtureOdds($fixture);
//         } catch (\Throwable $e) {
//             \Log::error('SportMonks odds sync failed', [
//                 'fixture_id' => $fixture->id,
//                 'sportmonks_id' => $fixture->sportmonks_id,
//                 'error' => $e->getMessage(),
//             ]);
//         }
//     }

//     return true;
// }
public function syncFixturePrediction(Fixture $fixture): bool
{
    $response = $this->request(
        "predictions/probabilities/fixtures/{$fixture->sportmonks_id}"
    );

    if (empty($response['data'])) {
        return false;
    }

    $data = $response['data'];

    $home = null;
    $draw = null;
    $away = null;

    foreach ($data as $item) {

        // type_id 237 = home / draw / away prediction
        if ((int) ($item['type_id'] ?? 0) !== 237) {
            continue;
        }

        $predictions = $item['predictions'] ?? [];

        $home = isset($predictions['home'])
            ? round((float) $predictions['home'], 2)
            : null;

        $draw = isset($predictions['draw'])
            ? round((float) $predictions['draw'], 2)
            : null;

        $away = isset($predictions['away'])
            ? round((float) $predictions['away'], 2)
            : null;

        break;
    }

    FixturePrediction::updateOrCreate(
        [
            'fixture_id' => $fixture->id,
        ],
        [
            'home_probability' => $home,
            'draw_probability' => $draw,
            'away_probability' => $away,
            'payload' => $data,
        ]
    );

    return true;
}

public function syncPredictions(): bool
{
    $fixtures = Fixture::whereBetween('starting_at', [
            now()->subHours(2)->format('Y-m-d H:i:s'),
            now()->addDays(7)->format('Y-m-d H:i:s'),
        ])
        ->orderBy('starting_at')
        ->limit(50)
        ->get();

    foreach ($fixtures as $fixture) {
        try {
            $this->syncFixturePrediction($fixture);
        } catch (\Throwable $e) {
            \Log::error('SportMonks prediction sync failed', [
                'fixture_id' => $fixture->id,
                'sportmonks_id' => $fixture->sportmonks_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    return true;
}

}
