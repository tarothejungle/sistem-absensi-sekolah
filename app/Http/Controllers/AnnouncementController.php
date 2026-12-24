<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public const ROLES = ['super_admin', ...User::ATTENDANCE_ROLES];

    public function index()
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::with('readers')->latest('id')->paginate(10),
        ]);
    }

    public function store(Request $request)
    {
        Announcement::create($this->validated($request));

        return back()->with('success', 'Pengumuman sudah ditambahkan.');
    }

    public function update(Request $request, Announcement $announcement)
    {
        $announcement->fill($this->validated($request));
        // Isi yang berubah harus dibaca ulang oleh semua orang.
        if ($announcement->isDirty(['title', 'body', 'link_url', 'link_label', 'roles'])) {
            $announcement->version++;
        }
        $announcement->save();

        return back()->with('success', 'Pengumuman sudah disimpan.');
    }

    public function toggle(Announcement $announcement)
    {
        $announcement->update(['status' => $announcement->status === 'aktif' ? 'nonaktif' : 'aktif']);

        return back()->with('success', $announcement->status === 'aktif' ? 'Pengumuman ditayangkan.' : 'Pengumuman tidak tayang lagi.');
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return back()->with('success', 'Pengumuman sudah dihapus.');
    }

    public function accept(Request $request)
    {
        // Kuncinya id pengumuman, isinya versi yang dibaca. Versi yang sudah berubah tidak dicatat, jadi muncul lagi.
        $versions = $request->validate([
            'accepted' => ['accepted'],
            'versions' => ['required', 'array'],
            'versions.*' => ['integer'],
        ])['versions'];

        DB::table('announcement_receipts')->insertOrIgnore(
            Announcement::visibleTo($request->user())
                ->filter(fn (Announcement $item) => (int) ($versions[$item->id] ?? 0) === $item->version)
                ->map(fn (Announcement $item) => [
                    'announcement_id' => $item->id,
                    'user_id' => $request->user()->id,
                    'version' => $item->version,
                    'accepted_at' => now(),
                ])
                ->all()
        );

        return back();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
            'link_url' => ['nullable', 'url:http,https', 'max:2048'],
            'link_label' => ['nullable', 'string', 'max:120'],
            'roles' => ['nullable', 'array'],
            'roles.*' => [Rule::in(self::ROLES)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', Rule::when($request->filled('starts_at'), ['after:starts_at'])],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
        ]);

        return ['roles' => array_values(array_unique($data['roles'] ?? [])) ?: null] + $data;
    }
}
