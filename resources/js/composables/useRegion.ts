import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Browsers report some zones under older or secondary names.
const aliases: Record<string, string> = {
    'Asia/Calcutta': 'IN',
    'Asia/Saigon': 'VN',
    'Europe/Kiev': 'UA',
    'America/Buenos_Aires': 'AR',
    'America/Chicago': 'US',
    'America/Denver': 'US',
    'America/Phoenix': 'US',
    'America/Los_Angeles': 'US',
    'America/Vancouver': 'CA',
    'Australia/Melbourne': 'AU',
    'Australia/Brisbane': 'AU',
    'Australia/Perth': 'AU',
};

/**
 * The home country only decides what is shown first. It is the saved workspace
 * country, else a guess from the browser time zone, else none.
 */
export function useRegion() {
    const page = usePage();
    const countries = computed(() => page.props.region?.countries ?? []);
    const saved = computed(() => page.props.region?.country ?? null);
    const guessed = computed(() => {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        return (
            countries.value.find((c) => c.tz === zone)?.code ??
            aliases[zone] ??
            null
        );
    });
    const country = computed(() => saved.value ?? guessed.value);
    const countryName = (code: string | null) =>
        countries.value.find((c) => c.code === code)?.name ?? code ?? '';
    const info = computed(
        () => countries.value.find((c) => c.code === country.value) ?? null,
    );

    return { countries, saved, guessed, country, countryName, info };
}
