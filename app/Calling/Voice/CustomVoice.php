<?php

namespace App\Calling\Voice;

/**
 * A voice the admin picked from ElevenLabs's library. It shows up in the agent voice list under its own name,
 * placed by the accent it has, and speaks on Retell with its imported copy and on ElevenLabs with the original.
 */
final class CustomVoice
{
    /** What the accent word in the library says about where the voice belongs: region, language to speak. */
    private const ACCENTS = [
        'nigerian' => ['NG', 'en-GB'], 'ghanaian' => ['GH', 'en-GB'], 'kenyan' => ['KE', 'en-GB'], 'south african' => ['ZA', 'en-GB'],
        'british' => ['GB', 'en-GB'], 'american' => ['US', 'en-US'], 'australian' => ['AU', 'en-AU'], 'indian' => ['IN', 'en-IN'],
        'canadian' => ['CA', 'en-CA'],
    ];

    /**
     * @param  array{voice_id: string, owner: string, name: string, gender: string, accent: string}  $library
     * @return array{id: string, name: string, gender: string, region: string, language: string, eleven_id: string, owner: string}
     */
    public static function fromLibrary(array $library, string $retellId): array
    {
        [$region, $language] = ['INT', 'en-US'];
        foreach (self::ACCENTS as $word => $found) {
            if (str_contains(strtolower($library['accent']), $word)) {
                [$region, $language] = $found;
                break;
            }
        }

        return [
            'id' => $retellId, 'name' => $library['name'], 'gender' => $library['gender'] === 'male' ? 'male' : 'female',
            'region' => $region, 'language' => $language, 'eleven_id' => $library['voice_id'], 'owner' => $library['owner'],
        ];
    }

    /**
     * The voice as an entry in the profile list.
     *
     * @param  array{id: string, name: string, gender: string, region: string, language: string, eleven_id: string, owner: string}  $voice
     * @return array<string, mixed>
     */
    public static function profile(array $voice): array
    {
        return [
            'id' => 'custom-'.$voice['id'], 'label' => $voice['name'], 'region' => $voice['region'], 'accent' => strtolower($voice['region']),
            'language' => $voice['language'], 'gender' => $voice['gender'], 'languages' => ['en'],
            'providers' => [
                'retell' => ['voice_id' => $voice['id'], 'language' => $voice['language'], 'support' => 'native'],
                'elevenlabs' => ['voice_id' => $voice['eleven_id'], 'language' => 'en', 'support' => 'native'],
                'signalwire' => ['voice_id' => null, 'language' => null, 'support' => 'unsupported'],
                'fake' => ['voice_id' => 'fake-voice-1', 'language' => $voice['language'], 'support' => 'native'],
            ],
        ];
    }
}
