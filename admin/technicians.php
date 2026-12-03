<?php
/**
 * Admin Technicians Management (CRUD Teknisi)
 * Fields: Nama, Nomor WhatsApp, Keahlian, Status Aktif
 */

declare(strict_types=1);

$adminPageTitle = 'Teknisi';
$adminActiveMenu = 'technicians';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $editId = validate_id($_POST['id'] ?? null);
        $name = trim((string)($_POST['name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $skills = trim((string)($_POST['skills'] ?? ''));
        $status = ($_POST['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';

        if ($name === '' || !is_valid_phone($phone) || $skills === '') {
            flash_set('error', 'Nama, Nomor WhatsApp valid, dan Keahlian wajib diisi.');
            redirect('admin/technicians.php' . ($editId ? '?edit=' . $editId : ''));
        }

        $normPhone = normalize_phone($phone);

        try {
            if ($editId !== null) {
                $stmt = $pdo->prepare('UPDATE technicians SET name = :name, phone = :phone, skills = :skills, status = :status WHERE id = :id');
                $stmt->execute([
                    'name'   => $name,
                    'phone'  => $normPhone,
                    'skills' => $skills,
                    'status' => $status,
                    'id'     => $editId,
                ]);
                flash_set('success', 'Data teknisi berhasil diperbarui.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO technicians (name, phone, skills, status) VALUES (:name, :phone, :skills, :status)');
                $stmt->execute([
                    'name'   => $name,
                    'phone'  => $normPhone,
                    'skills' => $skills,
                    'status' => $status,
                ]);
                flash_set('success', 'Teknisi baru berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            error_log('[RK PhoneCare Technicians Save Error] ' . $e->getMessage());
            flash_set('error', 'Gagal menyimpan data teknisi.');
        }
        redirect('admin/technicians.php');
    } elseif ($action === 'delete') {
        $delId = validate_id($_POST['id'] ?? null);
        if ($delId !== null) {
            try {
                $delStmt = $pdo->prepare('DELETE FROM technicians WHERE id = :id');
                $delStmt->execute(['id' => $delId]);
                flash_set('success', 'Data teknisi dihapus.');
            } catch (Throwable $e) {
                error_log('[RK PhoneCare Technicians Delete Error] ' . $e->getMessage());
                flash_set('error', 'Gagal menghapus teknisi.');
            }
        }
        redirect('admin/technicians.php');
    }
}

$editId = validate_id($_GET['edit'] ?? null);
$editTech = null;
if ($editId !== null) {
    $eStmt = $pdo->prepare('SELECT * FROM technicians WHERE id = :id LIMIT 1');
    $eStmt->execute(['id' => $editId]);
    $editTech = $eStmt->fetch() ?: null;
}

$technicians = [];
try {
    $technicians = $pdo->query(
        'SELECT t.*, COUNT(o.id) AS total_handled
         FROM technicians t
         LEFT JOIN service_orders o ON o.technician_id = t.id
         GROUP BY t.id
         ORDER BY t.status ASC, t.name ASC'
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Technicians List Error] ' . $e->getMessage());
}

require_once __DIR__ . '/../includes/admin-header.php';
?>

<div class="admin-grid-2">
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Daftar Teknisi (<?= count($technicians) ?>)</h2>
        </div>

        <?php if (empty($technicians)): ?>
            <div class="empty-inline">Belum ada data teknisi.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table responsive-table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>No. WhatsApp</th>
                            <th>Keahlian</th>
                            <th>Unit Ditangani</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($technicians as $tech): ?>
                            <tr>
                                <td data-label="Nama" style="font-weight:700;"><?= e($tech['name']) ?></td>
                                <td data-label="No. WhatsApp" class="mono"><?= e($tech['phone']) ?></td>
                                <td data-label="Keahlian"><?= e($tech['skills']) ?></td>
                                <td data-label="Unit Ditangani" class="mono"><?= (int)$tech['total_handled'] ?> Nota</td>
                                <td data-label="Status">
                                    <span class="badge <?= $tech['status'] === 'Aktif' ? 'badge-yellow' : 'badge-gray' ?>">
                                        <?= e($tech['status']) ?>
                                    </span>
                                </td>
                                <td data-label="Aksi">
                                    <div class="table-actions">
                                        <a href="<?= e(url('admin/technicians.php?edit=' . (int)$tech['id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                                        <form method="post" action="<?= e(url('admin/technicians.php')) ?>" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$tech['id'] ?>">
                                            <button type="submit"
                                                    class="btn btn-danger-outline btn-xs"
                                                    data-confirm="Hapus teknisi <?= e($tech['name']) ?>? Nota terkait akan tetap tersimpan."
                                                    data-confirm-title="Hapus Teknisi"
                                                    data-confirm-btn="Ya, Hapus"
                                                    data-confirm-variant="danger">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title"><?= $editTech ? 'Edit Teknisi' : 'Tambah Teknisi Baru' ?></h2>
            <?php if ($editTech): ?>
                <a href="<?= e(url('admin/technicians.php')) ?>" class="btn btn-outline btn-xs">Batal Edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= e(url('admin/technicians.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <?php if ($editTech): ?>
                <input type="hidden" name="id" value="<?= (int)$editTech['id'] ?>">
            <?php endif; ?>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="techName" class="form-label">Nama Teknisi <span class="req">*</span></label>
                <input type="text" id="techName" name="name" class="form-control" value="<?= e($editTech['name'] ?? '') ?>" required placeholder="Contoh: Rian">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="techPhone" class="form-label">Nomor WhatsApp <span class="req">*</span></label>
                <input type="tel" id="techPhone" name="phone" class="form-control mono" value="<?= e($editTech['phone'] ?? '') ?>" required placeholder="Contoh: 082396024774">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="techSkills" class="form-label">Keahlian <span class="req">*</span></label>
                <input type="text" id="techSkills" name="skills" class="form-control" value="<?= e($editTech['skills'] ?? '') ?>" required placeholder="Contoh: Software & Hardware">
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label for="techStatus" class="form-label">Status Aktif</label>
                <select id="techStatus" name="status" class="form-control">
                    <option value="Aktif" <?= ($editTech['status'] ?? 'Aktif') === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="Nonaktif" <?= ($editTech['status'] ?? '') === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>

            <button type="submit"
                    class="btn btn-yellow"
                    style="width:100%;"
                    data-confirm="<?= $editTech ? 'Simpan perubahan data teknisi ini?' : 'Tambahkan teknisi baru ini?' ?>"
                    data-confirm-title="<?= $editTech ? 'Simpan Perubahan' : 'Tambah Teknisi' ?>"
                    data-confirm-btn="Ya, Simpan">
                <?= $editTech ? 'Simpan Perubahan' : 'Tambah Teknisi' ?>
            </button>
        </form>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
