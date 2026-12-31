import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
export default function Welcome() {
    return (
        <main className="grid min-h-screen place-items-center bg-muted p-6">
            <Head title="Anuin Aja" />
            <section className="max-w-lg rounded-2xl border bg-card p-8 shadow-sm">
                <p className="text-sm font-medium text-muted-foreground">
                    SMP Marhas Margahayu Bandung
                </p>
                <h1 className="my-4 text-4xl font-bold tracking-tight">
                    Anuin Aja
                </h1>
                <p className="mb-8">
                    Presensi dan kedisiplinan siswa untuk staf sekolah dan orang
                    tua.
                </p>
                <Button asChild>
                    <Link href="/login">Masuk dengan akun sekolah</Link>
                </Button>
            </section>
        </main>
    );
}
