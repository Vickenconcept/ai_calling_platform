import { computed } from 'vue';
import type { Ref } from 'vue';
import type { SearchGroup } from '@/components/calling/SearchSelect.vue';
import { useRegion } from '@/composables/useRegion';
import type { VoiceProfile } from '@/types';

const hints: Record<string, string | undefined> = {
    approximate: 'Closest accent',
    unverified: 'Preview first',
    unsupported: 'Not available yet',
};

/**
 * Orders voices for a country: its own first, then others that speak its
 * languages, then everything else. Nothing is ever hidden.
 */
export function useVoiceGroups(
    voices: () => VoiceProfile[],
    languages: () => Record<string, string[]>,
    country: Ref<string>,
) {
    const { countryName } = useRegion();
    const place = (v: VoiceProfile) =>
        v.region === 'INT' ? 'International' : countryName(v.region);
    const option = (v: VoiceProfile) => ({
        value: v.id,
        label: v.label,
        hint: hints[v.support],
        keywords: `${place(v)} ${v.language}`,
    });
    const byPlace = (a: VoiceProfile, b: VoiceProfile) =>
        Number(b.region === 'INT') - Number(a.region === 'INT') ||
        place(a).localeCompare(place(b));

    const own = computed(() =>
        voices().filter((v) => v.region === country.value),
    );
    const alsoWorks = computed(() => {
        const spoken = languages()[country.value] ?? [];

        return voices()
            .filter(
                (v) =>
                    v.region !== country.value &&
                    (v.region === 'INT' ||
                        v.languages.some((l) => spoken.includes(l))),
            )
            .sort(byPlace);
    });

    const groups = computed<SearchGroup[]>(() => {
        const all = country.value === 'ALL';
        const shown = new Set(
            all ? [] : [...own.value, ...alsoWorks.value].map((v) => v.id),
        );
        const rest = voices()
            .filter((v) => !shown.has(v.id))
            .sort(byPlace);
        const restGroups = [...new Set(rest.map(place))].map((label) => ({
            label,
            options: rest.filter((v) => place(v) === label).map(option),
        }));

        if (all) {
            return restGroups;
        }

        return [
            {
                label: `Voices for ${countryName(country.value)}`,
                options: own.value.map(option),
            },
            {
                label: 'Also works there',
                options: alsoWorks.value.map(option),
            },
            ...restGroups,
        ].filter((g) => g.options.length);
    });

    /** The voice preselected for the chosen country. */
    const suggested = computed(
        () =>
            own.value.find((v) => v.support !== 'unsupported')?.id ??
            'int-english-female',
    );

    return { groups, suggested };
}
