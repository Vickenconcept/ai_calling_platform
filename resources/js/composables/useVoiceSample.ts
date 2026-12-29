import { useHttp } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { useTeamUrl } from '@/composables/useTeamUrl';

type Sample = { url: string | null; message?: string };

/** Plays a short recording of a voice. One voice plays at a time, and asking again stops it. */
export function useVoiceSample() {
    const { teamUrl } = useTeamUrl();
    const http = useHttp();
    const playing = ref<string | null>(null);
    const loading = ref<string | null>(null);
    const message = ref<string | null>(null);
    const known = new Map<string, Sample>();
    let audio: HTMLAudioElement | null = null;

    const stop = () => {
        audio?.pause();
        audio = null;
        playing.value = null;
    };

    async function toggle(profileId: string) {
        message.value = null;

        if (playing.value === profileId) {
            stop();

            return;
        }

        stop();
        loading.value = profileId;

        try {
            let sample = known.get(profileId);

            if (!sample) {
                sample = (await http.get(
                    teamUrl(`/calling/voices/${profileId}/sample`),
                )) as Sample;
                known.set(profileId, sample);
            }

            if (!sample.url) {
                message.value =
                    sample.message ??
                    'There is no recording of this voice yet.';

                return;
            }

            audio = new Audio(sample.url);
            audio.onended = () => {
                if (playing.value === profileId) {
                    playing.value = null;
                }
            };
            await audio.play();
            playing.value = profileId;
        } catch {
            audio = null;
            message.value = 'This sample could not be played just now.';
        } finally {
            loading.value = null;
        }
    }

    onBeforeUnmount(stop);

    return { playing, loading, message, toggle, stop };
}
