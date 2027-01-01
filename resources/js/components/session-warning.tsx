import { router, useHttp, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

export default function SessionWarning() {
    const { auth } = usePage().props;
    const [deadline, setDeadline] = useState(0);
    const [seconds, setSeconds] = useState<number | null>(null);
    const [error, setError] = useState(false);
    const { post, processing } = useHttp<
        Record<string, never>,
        { remaining: number }
    >();

    useEffect(() => {
        setDeadline(
            auth.idleSeconds ? Date.now() + auth.idleSeconds * 1000 : 0,
        );
        setSeconds(null);
    }, [auth]);

    useEffect(() => {
        if (!deadline) return;
        const controller = new AbortController();
        let checking = false;
        let warned = false;
        async function tick() {
            if (checking) return;
            const left = Math.ceil((deadline - Date.now()) / 1000);
            if (left > 120) return;
            if (warned && left > 0) {
                setSeconds(left);
                return;
            }
            // Another tab may have extended the session. Reading status never refreshes it.
            checking = true;
            try {
                const response = await fetch('/session/status', {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: controller.signal,
                });
                if (response.status === 401) {
                    window.location.replace('/login');
                    return;
                }
                if (!response.ok) throw new Error();
                const { remaining } = await response.json();
                if (remaining > 120 || (left <= 0 && remaining > 0)) {
                    setDeadline(Date.now() + remaining * 1000);
                    setSeconds(null);
                } else if (remaining > 0) {
                    warned = true;
                    setSeconds(remaining);
                } else window.location.replace('/login');
            } catch {
                if (controller.signal.aborted) return;
                if (left <= 0) window.location.replace('/login');
                else setSeconds(left);
            } finally {
                checking = false;
            }
        }
        const timer = window.setInterval(tick, 1000);
        document.addEventListener('visibilitychange', tick);
        return () => {
            controller.abort();
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', tick);
        };
    }, [deadline]);

    async function resume() {
        try {
            const { remaining } = await post('/session/continue');
            setDeadline(Date.now() + remaining * 1000);
            setSeconds(null);
            setError(false);
        } catch {
            setError(true);
        }
    }

    return (
        <Dialog open={seconds !== null}>
            <DialogContent className="[&>button]:hidden">
                <DialogTitle>Sesi Anda akan berakhir</DialogTitle>
                <DialogDescription>
                    Anda akan keluar dalam {seconds} detik. Lanjutkan sesi agar
                    perubahan yang belum disimpan tidak hilang.
                </DialogDescription>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        Sesi belum dapat diperpanjang. Periksa koneksi atau
                        masuk kembali.
                    </p>
                )}
                <div className="flex justify-end gap-2">
                    <Button
                        variant="outline"
                        disabled={processing}
                        onClick={() => router.post('/logout')}
                    >
                        Keluar
                    </Button>
                    <Button disabled={processing} onClick={resume}>
                        Lanjutkan sesi
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
