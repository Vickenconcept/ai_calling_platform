<?php

/*
|--------------------------------------------------------------------------
| Regional voice profiles
|--------------------------------------------------------------------------
| A profile is language + accent + voice, independent of any vendor. Per
| provider we record what it can really do:
|   support: native       a voice and language the provider offers for this accent
|            approximate  closest available language/voice; accent will differ
|            unverified   mapped on paper, must be listened to and confirmed
|            unsupported  provider cannot speak this language
| voice_id is null until someone has auditioned a voice. Nothing here claims a
| Nigerian-accented voice exists at a provider; that must be verified by ear
| (see docs/regional-voices.md).
*/
return [
    'profiles' => [
        [
            'id' => 'ng-english-female',
            'label' => 'Nigerian English (female)',
            'region' => 'NG', 'accent' => 'nigerian', 'language' => 'en-NG', 'gender' => 'female',
            'languages' => ['en'],
            'providers' => [
                'retell' => ['voice_id' => null, 'language' => 'en-GB', 'support' => 'approximate'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'en-NG', 'support' => 'native'],
            ],
        ],
        [
            'id' => 'ng-english-male',
            'label' => 'Nigerian English (male)',
            'region' => 'NG', 'accent' => 'nigerian', 'language' => 'en-NG', 'gender' => 'male',
            'languages' => ['en'],
            'providers' => [
                'retell' => ['voice_id' => null, 'language' => 'en-GB', 'support' => 'approximate'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'en-NG', 'support' => 'native'],
            ],
        ],
        [
            'id' => 'ng-pidgin',
            'label' => 'Nigerian Pidgin',
            'region' => 'NG', 'accent' => 'nigerian', 'language' => 'pcm', 'gender' => 'female',
            'languages' => ['pcm', 'en'],
            'providers' => [
                'retell' => ['voice_id' => null, 'language' => 'en-GB', 'support' => 'unverified'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'pcm', 'support' => 'native'],
            ],
        ],
        [
            'id' => 'ng-yoruba',
            'label' => 'Yoruba',
            'region' => 'NG', 'accent' => 'yoruba', 'language' => 'yo', 'gender' => 'female',
            'languages' => ['yo', 'en'],
            'providers' => [
                'retell' => ['voice_id' => null, 'language' => null, 'support' => 'unsupported'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'yo', 'support' => 'native'],
            ],
        ],
        [
            'id' => 'ng-igbo',
            'label' => 'Igbo',
            'region' => 'NG', 'accent' => 'igbo', 'language' => 'ig', 'gender' => 'female',
            'languages' => ['ig', 'en'],
            'providers' => [
                'retell' => ['voice_id' => null, 'language' => null, 'support' => 'unsupported'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'ig', 'support' => 'native'],
            ],
        ],
        [
            'id' => 'ng-hausa',
            'label' => 'Hausa',
            'region' => 'NG', 'accent' => 'hausa', 'language' => 'ha', 'gender' => 'male',
            'languages' => ['ha', 'en'],
            'providers' => [
                'retell' => ['voice_id' => null, 'language' => null, 'support' => 'unsupported'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'ha', 'support' => 'native'],
            ],
        ],
        [
            'id' => 'us-english-female',
            'label' => 'US English (female)',
            'region' => 'US', 'accent' => 'american', 'language' => 'en-US', 'gender' => 'female',
            'languages' => ['en'],
            'providers' => [
                'retell' => ['voice_id' => 'retell-Cimo', 'language' => 'en-US', 'support' => 'native'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => 'en-US', 'support' => 'native'],
            ],
        ],
    ],
];
