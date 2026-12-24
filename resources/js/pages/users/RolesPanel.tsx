import { forwardRef, useCallback, useEffect, useImperativeHandle, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { ResponsiveFormPanel } from '@/components/ResponsiveFormPanel';
import { useApi } from '@/lib/ApiProvider';

export const ROLE_MENUS = [
    { key: 'orders', label: 'Pesanan' },
    { key: 'catalog', label: 'Katalog' },
    { key: 'reports', label: 'Laporan' },
    { key: 'finance', label: 'Keuangan' },
    { key: 'users', label: 'Pengguna' },
    { key: 'settings', label: 'Pengaturan' },
] as const;

export type AccessRole = { id: number; name: string; slug: string; menu_permissions: string[]; users_count?: number };

export interface RolesPanelHandle { openCreate: () => void }

export const RolesPanel = forwardRef<RolesPanelHandle>(function RolesPanel(_props, ref) {
    const { api } = useApi();
    const [roles, setRoles] = useState<AccessRole[]>([]);
    const [loading, setLoading] = useState(true);
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<AccessRole | null>(null);
    const [name, setName] = useState('');
    const [menus, setMenus] = useState<string[]>(['orders']);

    const load = useCallback(async () => {
        setLoading(true);
        try { setRoles(await api.request<AccessRole[]>('/roles')); }
        catch (err) { toast.error(err instanceof Error ? err.message : 'Gagal memuat role'); }
        finally { setLoading(false); }
    }, [api]);

    useEffect(() => { void load(); }, [load]);

    function openCreate() {
        setEditing(null); setName(''); setMenus(['orders']); setOpen(true);
    }

    useImperativeHandle(ref, () => ({ openCreate }), []);

    function openEdit(role: AccessRole) {
        setEditing(role); setName(role.name); setMenus(role.menu_permissions); setOpen(true);
    }

    function toggleMenu(key: string, checked: boolean) {
        setMenus((current) => checked ? [...new Set([...current, key])] : current.filter((menu) => menu !== key));
    }

    async function save() {
        try {
            const payload = { name: name.trim(), menu_permissions: menus };
            if (editing) await api.update('roles', editing.id, payload);
            else await api.create('roles', payload);
            setOpen(false);
            toast.success(editing ? 'Role diperbarui' : 'Role ditambahkan');
            await load();
        } catch (err) { toast.error(err instanceof Error ? err.message : 'Gagal menyimpan role'); }
    }

    async function remove(role: AccessRole) {
        if (!window.confirm(`Hapus role ${role.name}?`)) return;
        try { await api.destroy('roles', role.id); toast.success('Role dihapus'); await load(); }
        catch (err) { toast.error(err instanceof Error ? err.message : 'Gagal menghapus role'); }
    }

    return <div className="flex flex-col gap-3">
        <p className="text-sm text-muted-foreground">Owner selalu memiliki semua akses. Role di bawah ini mengatur menu yang terlihat dan dapat digunakan oleh akun yang dipilih.</p>
        {loading ? <Skeleton className="h-20 w-full" /> : roles.length === 0 ? <Card><CardContent className="py-8 text-center text-sm text-muted-foreground">Belum ada role tambahan.</CardContent></Card> : roles.map((role) => <Card key={role.id}>
            <CardHeader className="flex-row items-start justify-between gap-3 space-y-0"><div><CardTitle className="text-base">{role.name}</CardTitle><CardDescription>{role.users_count ?? 0} akun · {role.menu_permissions.map((key) => ROLE_MENUS.find((menu) => menu.key === key)?.label ?? key).join(', ') || 'Tidak ada menu'}</CardDescription></div><div className="flex gap-2"><Button size="sm" variant="outline" onClick={() => openEdit(role)}>Ubah</Button><Button size="sm" variant="destructive" onClick={() => void remove(role)}>Hapus</Button></div></CardHeader>
        </Card>)}
        <ResponsiveFormPanel open={open} onOpenChange={setOpen} title={editing ? 'Ubah role' : 'Tambah role'} footer={<div className="flex gap-2"><Button variant="outline" className="flex-1" onClick={() => setOpen(false)}>Batal</Button><Button className="flex-1" onClick={() => void save()} disabled={!name.trim() || menus.length === 0}>Simpan role</Button></div>}>
            <FieldGroup><Field><FieldLabel>Nama role</FieldLabel><Input value={name} onChange={(event) => setName(event.target.value)} placeholder="Contoh: Kasir" /></Field><Field><FieldLabel>Menu yang bisa diakses</FieldLabel><div className="grid gap-2 sm:grid-cols-2">{ROLE_MENUS.map((menu) => <label key={menu.key} className="flex items-center gap-2 rounded-lg border p-3 text-sm"><Checkbox checked={menus.includes(menu.key)} onCheckedChange={(checked) => toggleMenu(menu.key, checked === true)} />{menu.label}</label>)}</div></Field></FieldGroup>
        </ResponsiveFormPanel>
    </div>;
});
