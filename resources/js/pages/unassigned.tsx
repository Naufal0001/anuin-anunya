import { Head } from '@inertiajs/react';
export default function Unassigned() {
    return (
        <main className="space-y-4 p-6">
            <Head title="Akses akun" />
            <h1 className="text-2xl font-semibold">
                Belum ada penugasan aktif
            </h1>
            <p>
                Hubungi admin sekolah untuk memeriksa peran dan penugasan kelas
                Anda serta memastikan semester sudah aktif dan sesuai tanggal
                hari ini.
            </p>
        </main>
    );
}
