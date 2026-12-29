<?php

/*
|--------------------------------------------------------------------------
| Voice profiles
|--------------------------------------------------------------------------
| A profile is language + accent + voice for a country, independent of any vendor. Every
| workspace can use every profile; the country only decides what is shown first.
|
| Per provider we record what it can really do:
|   native       confirmed voice and language for this accent
|   approximate  closest available language; the accent will differ
|   unverified   the provider lists the language, but nobody here has listened to it yet
|   unsupported  provider cannot speak this language (as far as we know)
| voice_id is null until someone has auditioned a voice (see docs/regional-voices.md).
*/
$profile = function (string $id, string $label, string $region, string $language, array $languages, ?string $retell, string $support, string $gender = 'female', ?string $voiceId = null) {
    return [
        'id' => $id, 'label' => $label, 'region' => $region, 'accent' => strtolower($region), 'language' => $language,
        'gender' => $gender, 'languages' => $languages,
        'providers' => [
            // A male profile never falls back to the female default voice: Retell has no Nigerian voice, so the closest male one speaks.
            'retell' => ['voice_id' => $voiceId ?? ($gender === 'male' ? '11labs-Anthony' : null), 'language' => $retell, 'support' => $support],
            // Same languages. SignalWire speaks its default (female) voice unless a profile is male, which gets a male one.
            'signalwire' => ['voice_id' => $gender === 'male' ? 'elevenlabs.adam' : null, 'language' => $retell, 'support' => $retell === null ? 'unsupported' : ($support === 'native' ? 'approximate' : $support)],
            // ElevenLabs voices are not chosen per profile yet either; its default voice speaks until one is.
            'elevenlabs' => ['voice_id' => null, 'language' => $retell, 'support' => $retell === null ? 'unsupported' : ($support === 'native' ? 'approximate' : $support)],
            'fake' => ['voice_id' => 'fake-voice-1', 'language' => $language, 'support' => 'native'],
        ],
    ];
};

$profiles = [
    // "INT" works for any country.
    $profile('int-english-female', 'International English (female)', 'INT', 'en-US', ['en'], 'en-US', 'native'),
    $profile('int-multilingual', 'Multilingual (follows the caller)', 'INT', 'multi', ['en', 'es', 'fr', 'de', 'pt', 'hi'], 'multi', 'unverified'),

    $profile('us-english-female', 'American English (female)', 'US', 'en-US', ['en'], 'en-US', 'native', 'female', 'retell-Cimo'),
    $profile('us-english-male', 'American English (male)', 'US', 'en-US', ['en'], 'en-US', 'unverified', 'male'),
    $profile('us-spanish', 'US Spanish', 'US', 'es-US', ['es'], 'es-419', 'unverified'),
    $profile('ca-english', 'Canadian English', 'CA', 'en-CA', ['en'], 'en-US', 'approximate'),
    $profile('ca-french', 'Canadian French', 'CA', 'fr-CA', ['fr'], 'fr-CA', 'unverified'),
    $profile('gb-english-female', 'British English (female)', 'GB', 'en-GB', ['en'], 'en-GB', 'unverified'),
    $profile('gb-english-male', 'British English (male)', 'GB', 'en-GB', ['en'], 'en-GB', 'unverified', 'male'),
    $profile('au-english', 'Australian English', 'AU', 'en-AU', ['en'], 'en-AU', 'unverified'),
    $profile('in-english', 'Indian English', 'IN', 'en-IN', ['en'], 'en-IN', 'unverified'),
    $profile('in-hindi', 'Hindi', 'IN', 'hi-IN', ['hi', 'en'], 'hi-IN', 'unverified'),

    $profile('ng-english-female', 'Nigerian English (female)', 'NG', 'en-NG', ['en'], 'en-GB', 'approximate'),
    $profile('ng-english-male', 'Nigerian English (male)', 'NG', 'en-NG', ['en'], 'en-GB', 'approximate', 'male'),
    $profile('ng-pidgin', 'Nigerian Pidgin', 'NG', 'pcm', ['pcm', 'en'], 'en-GB', 'unverified'),
    $profile('ng-yoruba', 'Yoruba', 'NG', 'yo', ['yo', 'en'], null, 'unsupported'),
    $profile('ng-igbo', 'Igbo', 'NG', 'ig', ['ig', 'en'], null, 'unsupported'),
    $profile('ng-hausa', 'Hausa', 'NG', 'ha', ['ha', 'en'], null, 'unsupported', 'male'),
    $profile('gh-english', 'Ghanaian English', 'GH', 'en-GH', ['en'], 'en-GB', 'approximate'),
    $profile('ke-english', 'Kenyan English', 'KE', 'en-KE', ['en'], 'en-GB', 'approximate'),
    $profile('ke-swahili', 'Swahili', 'KE', 'sw', ['sw', 'en'], null, 'unsupported'),
    $profile('za-english', 'South African English', 'ZA', 'en-ZA', ['en'], 'en-GB', 'approximate'),

    $profile('ae-arabic', 'Gulf Arabic', 'AE', 'ar-AE', ['ar', 'en'], null, 'unsupported'),
    $profile('eg-arabic', 'Egyptian Arabic', 'EG', 'ar-EG', ['ar'], null, 'unsupported'),
    $profile('fr-french', 'French', 'FR', 'fr-FR', ['fr'], 'fr-FR', 'unverified'),
    $profile('de-german', 'German', 'DE', 'de-DE', ['de'], 'de-DE', 'unverified'),
    $profile('es-spanish', 'Spanish (Spain)', 'ES', 'es-ES', ['es'], 'es-ES', 'unverified'),
    $profile('mx-spanish', 'Mexican Spanish', 'MX', 'es-MX', ['es'], 'es-419', 'unverified'),
    $profile('br-portuguese', 'Brazilian Portuguese', 'BR', 'pt-BR', ['pt'], 'pt-BR', 'unverified'),
    $profile('pt-portuguese', 'European Portuguese', 'PT', 'pt-PT', ['pt'], 'pt-PT', 'unverified'),
    $profile('it-italian', 'Italian', 'IT', 'it-IT', ['it'], 'it-IT', 'unverified'),
    $profile('nl-dutch', 'Dutch', 'NL', 'nl-NL', ['nl'], 'nl-NL', 'unverified'),
    $profile('jp-japanese', 'Japanese', 'JP', 'ja-JP', ['ja'], 'ja-JP', 'unverified'),
    $profile('cn-mandarin', 'Mandarin Chinese', 'CN', 'zh-CN', ['zh'], 'zh-CN', 'unverified'),
];

/*
| What ElevenLabs can really do for the accents that matter most here. Nigerian English has real Nigerian
| voices from its public voice library; Hausa and Swahili need its newer models; Yoruba only the newest one.
| Nigerian English, Igbo, Hausa, Yoruba and Pidgin are confirmed by real test calls (the account's model list does not show Igbo, but the
| newest model speaks it). Pidgin has no model of its own and is spoken with a Nigerian English voice.
| Nobody has listened to these yet, so they stay "unverified" until a test call confirms them.
| Library voices are added to the ElevenLabs account the first time an agent needs them.
*/
$elevenlabs = [
    'ng-english-female' => ['kRUG5Aq4biseM3kDMqeR', 'en', 'native'],
    'ng-english-male' => ['dwFDqlcxQW9oUmcloKnp', 'en', 'native'],
    'ng-pidgin' => ['kRUG5Aq4biseM3kDMqeR', 'en', 'native'],
    'ng-hausa' => [null, 'ha', 'native'],
    'ng-yoruba' => [null, 'yo', 'native'],
    'ng-igbo' => [null, 'ig', 'native'],
    'ke-swahili' => ['wH8tqJ1kiosLqV6XzghP', 'sw', 'unverified'],
    'ae-arabic' => [null, 'ar', 'unverified'],
    'eg-arabic' => [null, 'ar', 'unverified'],
];

foreach ($profiles as &$entry) {
    if (isset($elevenlabs[$entry['id']])) {
        [$voiceId, $language, $support] = $elevenlabs[$entry['id']];
        $entry['providers']['elevenlabs'] = ['voice_id' => $voiceId, 'language' => $language, 'support' => $support];
    }
}
unset($entry);

return [
    'profiles' => $profiles,

    // Public library voice => the account that owns it, which ElevenLabs needs to add it to ours.
    'elevenlabs_library' => [
        'kRUG5Aq4biseM3kDMqeR' => '74b06611f47a118234e4370e7fd0c050db329c236cbdb4cd0ed43931fd6878ae',
        'dwFDqlcxQW9oUmcloKnp' => '487dd12aa4832c4e75bb3751daca4522f6a056f13ba8b4afba762456991923c2',
        'wH8tqJ1kiosLqV6XzghP' => '692c01591b7abc7897f4db3612419980e9161d04dd680f97d380dd2950515ba5',
    ],
];
