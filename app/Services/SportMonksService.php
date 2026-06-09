<?php

namespace App\Services;

use App\Models\League;
use App\Models\Team;
use App\Models\Fixture;
use App\Models\FixtureEvent;
use App\Models\FixtureStatistic;
use App\Models\FixtureLineup;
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

public function syncFixturesByDate(string $date)
{
    $response = $this->request(
        "fixtures/date/{$date}",
        [
            'include' => 'participants;scores'
        ]
    );

    if (empty($response['data'])) {
        return false;
    }

    foreach ($response['data'] as $fixture) {

        $homeSportmonksId = null;
        $awaySportmonksId = null;

        foreach ($fixture['participants'] ?? [] as $participant) {

            if (($participant['meta']['location'] ?? null) === 'home') {
                $homeSportmonksId = $participant['id'];
            }

            if (($participant['meta']['location'] ?? null) === 'away') {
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
                'league_id'   => $league->id,
                'home_team_id'=> $homeTeam->id,
                'away_team_id'=> $awayTeam->id,
                'season_id'   => $fixture['season_id'] ?? null,
                'state_id'    => $fixture['state_id'] ?? null,
                'starting_at' => $fixture['starting_at'],
                'home_score'  => $homeScore,
                'away_score'  => $awayScore,
                'result_info' => $fixture['result_info'] ?? null,
            ]
        );
    }

    return true;
}

public function syncFixtureDetails(Fixture $fixture)
{
    $response = $this->request(
        "fixtures/{$fixture->sportmonks_id}",
        [
            'include' => 'events;lineups;statistics'
        ]
    );

    if (empty($response['data'])) {
        return false;
    }

    $data = $response['data'];

  // Sync Events
   

    foreach ($data['events'] ?? [] as $event) {

        FixtureEvent::updateOrCreate(
            [
                'sportmonks_event_id' => $event['id']
            ],
            [
                'fixture_id'    => $fixture->id,
                'team_id'       => null,
                'player_id'     => null,
                'minute'        => $event['minute'] ?? null,
                'event_type_id' => $event['type_id'] ?? null,
                'payload'       => $event,
            ]
        );
    }


    // Sync Statistics
   

    foreach ($data['statistics'] ?? [] as $statistic) {

        FixtureStatistic::updateOrCreate(
            [
                'sportmonks_statistic_id' => $statistic['id']
            ],
            [
                'fixture_id'     => $fixture->id,
                'participant_id' => $statistic['participant_id'] ?? null,
                'type_id'        => $statistic['type_id'] ?? null,
                'value'          => $statistic['data']['value'] ?? null,
                'location'       => $statistic['location'] ?? null,
            ]
        );
    }

    // Sync Lineups
    
    foreach ($data['lineups'] ?? [] as $lineup) {

        FixtureLineup::updateOrCreate(
            [
                'sportmonks_lineup_id' => $lineup['id']
            ],
            [
                'fixture_id' => $fixture->id,
                'team_id'    => $lineup['team_id'] ?? null,
                'player_id'  => $lineup['player_id'] ?? null,
                'position_id'=> $lineup['position_id'] ?? null,
                'jersey_number' => $lineup['jersey_number'] ?? null,
                'formation_position' => $lineup['formation_position'] ?? null,
            ]
        );
    }

    return true;
}


}
