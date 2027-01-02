import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
export default function Dashboard({
    activeYear,
    tasks,
    actions,
}: {
    activeYear: { name: string; semester: string } | null;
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
                    <p>
                        {activeYear
                            ? 'Semester aktif · ' +
                              activeYear.name +
                              ' · ' +
                              (activeYear.semester === 'odd'
                                  ? 'Ganjil'
                                  : 'Genap')
                            : 'Aktifkan semester terlebih dahulu untuk membuka pencatatan presensi dan insiden.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href="/attendance-recap">Rekap presensi</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/academic-years">
                                Tahun ajaran dan semester
                            </Link>
                        </Button>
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
                                {t.action.startsWith('attendance.') ? (
                                    <Link
                                        className="underline"
                                        href={
                                            '/classes/' +
                                            t.class_id +
                                            '/attendance'
                                        }
                                    >
                                        Presensi harian · {actions[t.action]}
                                    </Link>
                                ) : t.action === 'reports' ? (
                                    <Link
                                        className="underline"
                                        href={
                                            '/attendance-recap?room=' +
                                            t.class_id
                                        }
                                    >
                                        Rekap presensi
                                    </Link>
                                ) : ['violation', 'guidance'].includes(
                                      t.action,
                                  ) ? (
                                    <Link
                                        className="underline"
                                        href={
                                            '/classes/' +
                                            t.class_id +
                                            '/violations'
                                        }
                                    >
                                        {actions[t.action]}
                                    </Link>
                                ) : t.action === 'tardiness' ? (
                                    <Link
                                        className="underline"
                                        href={
                                            '/classes/' +
                                            t.class_id +
                                            '/pending-tardiness'
                                        }
                                    >
                                        Keterlambatan tanpa catatan
                                    </Link>
                                ) : t.action === 'view' ? (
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
