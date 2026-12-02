<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KhanzaAccounts
{
    private function database(): Connection
    {
        abort_unless(filled(config('simrs.khanza_auth.identifier_key')) && filled(config('simrs.khanza_auth.password_key')), 503);

        return DB::connection('khanza');
    }

    public function rows(bool $admin): array
    {
        $db = $this->database();
        $identifier = $admin ? 'usere' : 'id_user';
        $accounts = $db->table($admin ? 'admin' : 'user')->selectRaw(
            "CAST(AES_DECRYPT($identifier, ?) AS CHAR) AS account_id",
            [config('simrs.khanza_auth.identifier_key')],
        );
        $list = $db->query()->fromSub($accounts, 'account')->whereNotNull('account.account_id')->orderBy('account.account_id')
            ->select('account.account_id');
        if (! $admin) {
            $joinId = in_array($db->getDriverName(), ['mariadb', 'mysql'], true)
                ? $db->raw('CONVERT(account.account_id USING latin1) COLLATE latin1_swedish_ci')
                : 'account.account_id';
            $list->leftJoin('pegawai as staff', 'staff.nik', '=', $joinId)
                ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', $joinId)
                ->leftJoin('petugas as officer', 'officer.nip', '=', $joinId)
                ->selectRaw('COALESCE(staff.nama, doctor.nm_dokter, officer.nama) AS name');
        }

        return $list->get()->all();
    }

    public function isActiveAdmin(User $user): bool
    {
        foreach ($this->rows(true) as $account) {
            if ($user->khanza_identity === hash('sha256', "admin\0".$account->account_id)) {
                return true;
            }
        }

        return false;
    }

    public function name(string $id): ?string
    {
        $db = $this->database();

        return $db->table('pegawai')->where('nik', $id)->value('nama')
            ?? $db->table('dokter')->where('kd_dokter', $id)->value('nm_dokter')
            ?? $db->table('petugas')->where('nip', $id)->value('nama');
    }

    public function password(bool $admin, string $id): ?string
    {
        $column = $admin ? 'passworde' : 'password';

        return $this->account($this->database(), $admin, $id)
            ->selectRaw("CAST(AES_DECRYPT($column, ?) AS CHAR) AS value", [config('simrs.khanza_auth.password_key')])
            ->first()?->value;
    }

    public function permissions(string $id): array
    {
        $db = $this->database();
        $columns = array_values(array_diff($db->getSchemaBuilder()->getColumnListing('user'), ['id_user', 'password']));

        return $columns === [] ? [] : (array) $this->account($db, false, $id)->first($columns);
    }

    public function write(bool $admin, string $id, ?string $selected, string $password, string $operation, User $actor): void
    {
        $db = $this->database();
        $table = $admin ? 'admin' : 'user';
        $idColumn = $admin ? 'usere' : 'id_user';
        $passwordColumn = $admin ? 'passworde' : 'password';
        $db->transaction(function () use ($db, $admin, $id, $selected, $password, $operation, $actor, $table, $idColumn, $passwordColumn): void {
            if ($admin) {
                $admins = $db->table('admin')->lockForUpdate()->get(['usere']);
                if ($operation === 'delete' && $admins->whereNotNull('usere')->count() <= 1) {
                    throw ValidationException::withMessages(['account' => 'Sisakan minimal satu akun admin.']);
                }
            }
            if ($selected !== null && $this->account($db, $admin, $selected)->lockForUpdate()->get([$idColumn])->count() !== 1) {
                throw ValidationException::withMessages(['account' => 'Akun sudah berubah atau ID tercatat lebih dari sekali.']);
            }
            if ($admin && $operation === 'delete' && $selected !== null && $actor->khanza_identity === hash('sha256', "admin\0".$selected)) {
                throw ValidationException::withMessages(['account' => 'Masuk dengan akun admin lain untuk menghapus akun ini.']);
            }
            if ($operation === 'delete') {
                $this->account($db, $admin, $selected)->delete();

                return;
            }
            if (! $admin && $id !== $selected && $this->name($id) === null) {
                throw ValidationException::withMessages(['account' => 'ID dokter atau petugas tidak ditemukan di Khanza.']);
            }
            if ($id !== $selected && $this->account($db, $admin, $id)->lockForUpdate()->first([$idColumn]) !== null) {
                throw ValidationException::withMessages(['account' => 'ID akun sudah digunakan.']);
            }

            $columns = [$idColumn];
            $expressions = ['AES_ENCRYPT(?, ?)'];
            $bindings = [$id, config('simrs.khanza_auth.identifier_key')];
            if ($password !== '') {
                $columns[] = $passwordColumn;
                $expressions[] = 'AES_ENCRYPT(?, ?)';
                array_push($bindings, $password, config('simrs.khanza_auth.password_key'));
            }
            if ($selected !== null) {
                $assignments = ["$idColumn = AES_ENCRYPT(?, ?)"];
                if ($password !== '') {
                    $assignments[] = "$passwordColumn = AES_ENCRYPT(?, ?)";
                }
                $db->update("UPDATE {$db->getQueryGrammar()->wrapTable($table)} SET ".implode(', ', $assignments)." WHERE $idColumn = AES_ENCRYPT(?, ?)", [
                    ...$bindings, $selected, config('simrs.khanza_auth.identifier_key'),
                ]);

                return;
            }
            if (! $admin) {
                foreach ($db->getSchemaBuilder()->getColumns('user') as $column) {
                    if (! $column['nullable'] && $column['default'] === null && ! in_array($column['name'], $columns, true)) {
                        $columns[] = $column['name'];
                        $expressions[] = '?';
                        $bindings[] = 'false';
                    }
                }
            }
            $grammar = $db->getQueryGrammar();
            $fields = implode(', ', array_map($grammar->wrap(...), $columns));
            $placeholders = implode(', ', $expressions);
            $db->insert("INSERT INTO {$grammar->wrapTable($table)} ($fields) VALUES ($placeholders)", $bindings);
        }, attempts: 3);
    }

    private function account(Connection $db, bool $admin, string $id): Builder
    {
        $identifier = $admin ? 'usere' : 'id_user';

        return $db->table($admin ? 'admin' : 'user')
            ->whereRaw("$identifier = AES_ENCRYPT(?, ?)", [$id, config('simrs.khanza_auth.identifier_key')]);
    }
}
