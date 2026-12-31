<?php

//	Selbsttest der Zeiteinträge ohne myfactory:  php tests/hiring-time.php

use Supsign\LaravelMfSoap\MyFactorySoapApi;

require __DIR__.'/../src/MyFactorySoapApi.php';

function check(bool $condition, string $message)
{
	if (!$condition) {
		throw new Exception($message);
	}
}

$client = new class
{
	public $calls = [];
	public $result = null;

	public function __call($operation, $arguments)
	{
		$this->calls[] = [$operation, $arguments[0]];

		return (object)[$operation.'Result' => $this->result];
	}
};

//	Ohne Konstruktor: der lädt die WSDL aus dem Live-System
$reflection = new ReflectionClass(MyFactorySoapApi::class);
$api = $reflection->newInstanceWithoutConstructor();
$api->client = $client;
$reflection->getProperty('request')->setValue($api, ['UserName' => 'user', 'Password' => 'secret']);
$login = ['UserName' => 'user', 'Password' => 'secret'];

$entry = [
	'TimeTypeID' => 29,
	'ActivityID' => 16,
	'WorkingDate' => '2026-10-28T00:00:00',
	'StartTime' => '1900-01-01T16:30:00',
	'EndTime' => '1900-01-01T17:30:00',
	'Amount' => 1.25,
	'ResourceID' => 10,
	'EntityID' => 6100,
	'RecordID' => 412,
	'EntryDesc' => 'Test',
];

$client->result = (object)['ResponseCode' => 'OK', 'HiringTime' => (object)['EntryID' => 55963]];
$response = $api->putHiringTime($entry);
[$operation, $request] = end($client->calls);
$expected = $login + ['HiringTime' => $entry + ['EntryID' => 0, 'IsCalculated' => false]];
ksort($expected['HiringTime']);
ksort($request['HiringTime']);
check($operation === 'PutHiringTime' && $request === $expected, 'putHiringTime schickt die Felder unverändert mit Anmeldung');
check($response->PutHiringTimeResult->HiringTime->EntryID === 55963, 'OK liefert die EntryID');

$api->putHiringTime(['EntryID' => 55963, 'IsCalculated' => true] + $entry);
$request = end($client->calls)[1]['HiringTime'];
check($request['EntryID'] === 0 && $request['IsCalculated'] === false, 'EntryID bleibt 0 und IsCalculated false, auch wenn der Aufrufer anderes schickt');

$client->result = (object)['ResponseCode' => 'ERROR', 'ErrCode' => '12', 'ErrMsg' => 'Entität ist dem Zeittyp nicht hinterlegt'];
$result = $api->putHiringTime($entry)->PutHiringTimeResult;
check($result->ErrCode === '12' && $result->ErrMsg === 'Entität ist dem Zeittyp nicht hinterlegt', 'ERROR liefert ErrCode und ErrMsg');

$api->getHiringTimes(['ResourceID' => 10]);
check(end($client->calls) === ['GetHiringTimes', $login + ['HiringTimeCondition' => ['ResourceID' => 10]]], 'getHiringTimes schickt die Bedingung');

$api->getHiringTimeTypes();
check(end($client->calls) === ['GetHiringTimeTypes', $login], 'getHiringTimeTypes schickt nur die Anmeldung');

$api->getProjectActivities();
check(end($client->calls) === ['GetProjectActivities', $login], 'getProjectActivities schickt nur die Anmeldung');

echo "OK\n";
