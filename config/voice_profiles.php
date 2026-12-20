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
            'retell' => ['voice_id' => $voiceId, 'language' => $retell, 'support' => $support],
            // Same languages; no SignalWire voice has been chosen per profile yet, so its default voice is used.
            'signalwire' => ['voice_id' => null, 'language' => $retell, 'support' => $retell === null ? 'unsupported' : ($support === 'native' ? 'approximate' : $support)],
            // ElevenLabs voices are not chosen per profile yet either; its default voice speaks until one is.
            'elevenlabs' => ['voice_id' => null, 'language' => $retell, 'support' => $retell === null ? 'unsupported' : ($support === 'native' ? 'approximate' : $support)],
            'fake' => ['voice_id' => 'fake-voice-1', 'language' => $language, 'support' => 'native'],
        ],
    ];
};

return [
    'profiles' => [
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
    ],
];
