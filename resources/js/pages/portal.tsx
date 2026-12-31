import { Head } from '@inertiajs/react';
export default function Portal({ childrenNames }: { childrenNames: string[] }) {
    return (
        <main className="space-y-5 p-6">
            <Head title="Portal anak" />
            <h1 className="text-2xl font-semibold">Portal anak</h1>
            {childrenNames.length ? (
                <ul className="divide-y rounded-xl border">
                    {childrenNames.map((name, i) => (
                        <li key={i} className="p-4">
                            {name}
                        </li>
                    ))}
                </ul>
            ) : (
                <p>Belum ada anak yang terhubung. Hubungi admin sekolah.</p>
            )}
        </main>
    );
}
