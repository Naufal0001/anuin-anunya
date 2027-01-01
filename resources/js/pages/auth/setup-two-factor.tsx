import { Form, Head } from '@inertiajs/react';
import ManageTwoFactor from '@/components/manage-two-factor';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';

export default function SetupTwoFactor() {
    return (
        <>
            <Head title="Aktifkan 2FA admin" />
            <ManageTwoFactor canManageTwoFactor requiresConfirmation />
            <Form {...logout.form()}>
                <Button variant="link" className="w-full">
                    Keluar
                </Button>
            </Form>
        </>
    );
}

SetupTwoFactor.layout = {
    title: 'Aktifkan 2FA admin',
    description:
        'Admin wajib memakai autentikasi dua faktor. Pilih Aktifkan 2FA, pindai kode QR dengan aplikasi autentikator, lalu konfirmasi kode enam digit untuk membuka akses. Simpan kode pemulihan baru di pengaturan keamanan.',
};
