import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
export default function Dashboard({
    tasks,
    actions,
}: {
    tasks: { class_id: number; name: string; action: string }[];
    actions: Record<string, string>;
}) {
    const { user, role } = usePage().props.auth;
    return (
        <main className="space-y-6 p-5 md:p-10">
            <Head title="Dashboard" />
            <h1 className="text-2xl font-semibold">
                Selamat datang, {user.name}
            </h1>
            {role === 'admin' ? (
                <section className="space-y-4 rounded-xl border p-6">
                    <h2 className="font-medium">Administrasi sekolah</h2>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link href="/accounts">Kelola akun dan izin</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/permission-templates">
                                Atur template izin
                            </Link>
                        </Button>
                    </div>
                </section>
            ) : (
                <section>
                    <h2 className="mb-3 font-medium">Penugasan aktif</h2>
                    <ul className="divide-y">
                        {tasks.map((t) => (
                            <li
                                key={t.class_id + t.action}
                                className="flex gap-6 py-3"
                            >
                                <strong>{t.name}</strong>
                                {t.action === 'view' ? (
                                    <Link
                                        className="underline"
                                        href={
                                            '/classes/' +
                                            t.class_id +
                                            '/students'
                                        }
                                    >
                                        Daftar siswa
                                    </Link>
                                ) : (
                                    actions[t.action]
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </main>
    );
}
