<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\GoogleCalendar\Event;
use Carbon\Carbon;
use Google_Client;
use Google_Service_Calendar;

class GoogleCalendarController extends Controller
{
    private function getClient()
    {
        $client = new Google_Client();
        $client->setApplicationName('Google Calendar API PHP');
        $client->setScopes(Google_Service_Calendar::CALENDAR);
        $client->setAuthConfig(storage_path('app/google-calendar/oauth-credentials.json'));
        $client->setAccessType('offline');
        $client->setPrompt('select_account consent');
        $client->setRedirectUri(url('/google/callback'));

        $tokenPath = storage_path('app/google-calendar/oauth-token.json');
        if (file_exists($tokenPath)) {
            $accessToken = json_decode(file_get_contents($tokenPath), true);
            if ($accessToken && !empty($accessToken)) {
                $client->setAccessToken($accessToken);
            }
        }

        if ($client->isAccessTokenExpired()) {
            if ($client->getRefreshToken()) {
                $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
                file_put_contents($tokenPath, json_encode($client->getAccessToken()));
            }
        }

        return $client;
    }

    public function redirectToGoogle()
    {
        $client = $this->getClient();
        $authUrl = $client->createAuthUrl();
        return redirect($authUrl);
    }

    public function handleGoogleCallback(Request $request)
    {
        $client = $this->getClient();

        if ($request->has('code')) {
            $token = $client->fetchAccessTokenWithAuthCode($request->code);

            if (isset($token['error'])) {
                return redirect('/')->with('error', 'Erro na autenticação: ' . $token['error']);
            }

            $tokenPath = storage_path('app/google-calendar/oauth-token.json');
            file_put_contents($tokenPath, json_encode($token));

            return redirect('/')->with('success', 'Autenticação realizada com sucesso!');
        }

        return redirect('/')->with('error', 'Código de autorização não encontrado.');
    }

    public function store(Request $request)
    {
        $this->redirectToGoogle();

        $request->validate([
            'title' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
        ]);

        try {
            $event = Event::create([
                'name' => $request->title,
                'startDateTime' => Carbon::parse($request->start_date),
                'endDateTime' => Carbon::parse($request->end_date),
            ]);

            return redirect('/')->with('success', 'Evento criado com sucesso no Google Calendar!');
        } catch (\Exception $e) {
            if (
                strpos($e->getMessage(), 'invalid_grant') !== false ||
                strpos($e->getMessage(), 'unauthorized') !== false
            ) {
                return redirect('/google/auth')->with('error', 'Por favor, autorize o acesso ao Google Calendar.');
            }

            return redirect('/')->with('error', 'Erro ao criar evento: ' . $e->getMessage());
        }
    }
}
