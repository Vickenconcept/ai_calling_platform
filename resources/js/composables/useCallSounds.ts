import { onBeforeUnmount, ref } from 'vue';

const STORAGE_KEY = 'call-sound-muted';

/** One ring: two short bursts, then a pause (the double ring most phones in Nigeria and the UK play). */
const RING_CYCLE_MS = 3000;
const RING_BURSTS: [number, number][] = [
    [0, 0.4],
    [0.6, 0.4],
];
const RING_VIBRATION = [400, 200, 400];

/**
 * The ringing, connect and hang-up sounds of a phone, with a buzz on devices that can vibrate.
 * It only plays on this device while the call goes out, so it feels like a real call even though the
 * real ringing happens on the other phone. Browsers need a tap first: call unlock() from the click that places the call.
 */
export function useCallSounds() {
    const muted = ref(readMuted());
    let context: AudioContext | null = null;
    let ringTimer: ReturnType<typeof setInterval> | undefined;

    function readMuted(): boolean {
        try {
            return localStorage.getItem(STORAGE_KEY) === '1';
        } catch {
            return false;
        }
    }

    /** Must run from a tap or click, or the browser keeps the sound off. */
    function unlock(): void {
        const Audio =
            window.AudioContext ??
            (window as unknown as { webkitAudioContext?: typeof AudioContext })
                .webkitAudioContext;

        if (!Audio) {
            return;
        }

        context ??= new Audio();

        if (context.state === 'suspended') {
            void context.resume();
        }
    }

    function tone(
        frequencies: number[],
        startIn: number,
        length: number,
        volume = 0.1,
    ): void {
        if (!context || muted.value) {
            return;
        }

        const start = context.currentTime + startIn;
        const gain = context.createGain();
        // A short fade in and out stops the clicks a hard start or stop makes.
        gain.gain.setValueAtTime(0, start);
        gain.gain.linearRampToValueAtTime(volume, start + 0.02);
        gain.gain.setValueAtTime(volume, start + length - 0.03);
        gain.gain.linearRampToValueAtTime(0, start + length);
        gain.connect(context.destination);

        frequencies.forEach((frequency) => {
            const oscillator = context!.createOscillator();
            oscillator.frequency.value = frequency;
            oscillator.connect(gain);
            oscillator.start(start);
            oscillator.stop(start + length);
        });
    }

    function buzz(pattern: number | number[]): void {
        if (!muted.value && 'vibrate' in navigator) {
            navigator.vibrate(pattern);
        }
    }

    function ringOnce(): void {
        RING_BURSTS.forEach(([at, length]) => tone([400, 450], at, length));
        buzz(RING_VIBRATION);
    }

    /** Rings until stop() is called. */
    function ring(): void {
        if (ringTimer) {
            return;
        }

        ringOnce();
        ringTimer = setInterval(ringOnce, RING_CYCLE_MS);
    }

    function stop(): void {
        clearInterval(ringTimer);
        ringTimer = undefined;

        if ('vibrate' in navigator) {
            navigator.vibrate(0);
        }
    }

    /** Two rising notes and a short buzz: the other side picked up. */
    function connected(): void {
        stop();
        tone([660], 0, 0.12);
        tone([880], 0.14, 0.18);
        buzz(80);
    }

    /** Three falling notes and a longer buzz: the call did not go through, or it is over. */
    function ended(): void {
        stop();
        [480, 400, 330].forEach((frequency, index) =>
            tone([frequency], index * 0.22, 0.18),
        );
        buzz([120, 80, 120]);
    }

    function toggleMuted(): void {
        muted.value = !muted.value;

        try {
            localStorage.setItem(STORAGE_KEY, muted.value ? '1' : '0');
        } catch {
            // Private mode: the choice lasts until the page closes.
        }

        if (muted.value) {
            stop();
        }
    }

    onBeforeUnmount(() => {
        stop();
        void context?.close();
        context = null;
    });

    return { muted, unlock, ring, stop, connected, ended, toggleMuted };
}
