<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Settings;
use App\Filament\Resources;
use App\Filament\Widgets;
use App\Models\Gallery;
use App\Models\Invoice;
use App\Models\ScheduleDate;
use App\Models\Topic;
use App\Models\Venue;
use App\Models\Post;
use App\Models\Registration;
use App\Models\Training;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Gallery::create(['title' => 'Dokumentasi Uji', 'images' => [], 'event_date' => now()]);
    }

    public function test_public_pages_render(): void
    {
        $training = Training::first();
        $post = Post::first();

        foreach ([
            '/', '/jadwal', '/jadwal?status=selesai', '/jadwal?kategori=bimtek-kearsipan&bulan='.now()->format('Y-m'),
            '/kalender', '/kalender?bulan=2027-01', '/materi-bimtek', '/materi-bimtek?kategori=bimtek-keuangan', '/galeri',
            '/galeri/dokumentasi-uji', '/sertifikat', '/sertifikat?kode=TIDAK-ADA',
            '/kontak', '/faq', '/cari?q=bimtek', '/cari?q=makassar', '/tentang-kami', '/sitemap.xml',
            '/kegiatan', '/portofolio', '/portofolio?page=2', '/?kategori=bimtek-kearsipan',
            '/jadwal?tahun=2027',
            route('trainings.show', $training, false), route('registrations.create', $training, false),
            route('posts.show', $post, false),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('trainings.invitation', $training))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_certificate_lookup_finds_attended_participant(): void
    {
        $r = Registration::whereNotNull('certificate_number')->first();

        $this->get('/sertifikat?kode='.urlencode($r->certificate_number))->assertOk()->assertSee('Sertifikat valid')->assertSee($r->name);
    }

    public function test_participant_can_register(): void
    {
        Mail::fake();
        $training = Training::upcoming()->get()->first(fn ($t) => $t->can_register);

        $response = $this->post(route('registrations.store', $training), [
            'institution' => 'BPKAD Uji',
            'participants' => [['name' => 'Peserta Uji', 'email' => 'uji@example.com', 'phone' => '081234567890']],
            'package' => $training->prices[0]['name'],
            'agree' => '1',
        ]);

        $registration = Registration::where('email', 'uji@example.com')->firstOrFail();
        $response->assertRedirect(route('registrations.show', $registration->code));
        $this->assertSame((int) $training->prices[0]['price'], (int) $registration->price);
        $this->assertSame($registration->price, $registration->invoice->amount);
        Mail::assertSent(\App\Mail\RegistrationReceived::class);
        $this->get(route('registrations.show', $registration->code))->assertOk()->assertSee($registration->code)->assertSee($registration->invoice->number);
    }

    public function test_group_registration_shares_one_invoice(): void
    {
        Mail::fake();
        $training = Training::upcoming()->get()->first(fn ($t) => $t->can_register && $t->remaining_quota >= 3);
        $price = (int) $training->prices[0]['price'];

        $this->post(route('registrations.store', $training), [
            'institution' => 'Pemkab Rombongan',
            'participants' => [
                ['name' => 'Ketua Rombongan', 'email' => 'ketua@example.com', 'phone' => '081234567890'],
                ['name' => 'Anggota Satu', 'nip' => '1990', 'position' => 'Bendahara'],
                ['name' => 'Anggota Dua', 'email' => 'dua@example.com'],
            ],
            'package' => $training->prices[0]['name'],
            'agree' => '1',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::where('institution', 'Pemkab Rombongan')->firstOrFail();
        $this->assertSame(3, $invoice->registrations()->count());
        $this->assertSame($price * 3, $invoice->amount);
        $this->assertSame('Ketua Rombongan', $invoice->contact_name);
        // Missing contact details fall back to the group contact.
        $this->assertSame('ketua@example.com', Registration::where('name', 'Anggota Satu')->value('email'));
        $this->assertSame('dua@example.com', Registration::where('name', 'Anggota Dua')->value('email'));
        Mail::assertSent(\App\Mail\RegistrationReceived::class, 1);
    }

    public function test_registration_rejects_unknown_package_missing_consent_and_contact(): void
    {
        $training = Training::upcoming()->get()->first(fn ($t) => $t->can_register);

        $this->post(route('registrations.store', $training), [
            'institution' => 'Y',
            'participants' => [['name' => 'X'], ['name' => '']],
            'package' => 'Paket Palsu',
        ])->assertSessionHasErrors(['package', 'agree', 'participants.0.email', 'participants.0.phone', 'participants.1.name']);
    }

    public function test_payment_proof_upload_verification_and_documents(): void
    {
        Mail::fake();
        Storage::fake('public');
        $registration = Registration::where('payment_status', 'unpaid')->where('status', '!=', 'cancelled')->firstOrFail();
        $invoice = $registration->invoice;
        $this->assertSame('unpaid', $invoice->status);

        $this->get(route('registrations.invoice', $registration->code))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('registrations.receipt', $registration->code))->assertNotFound();

        $this->post(route('registrations.proof', $registration->code), ['proof' => UploadedFile::fake()->image('bukti.jpg')])
            ->assertRedirect(route('registrations.show', $registration->code));
        $invoice->refresh();
        $this->assertSame('waiting', $invoice->status);
        Storage::disk('public')->assertExists($invoice->payment_proof);
        Mail::assertSent(\App\Mail\PaymentProofUploaded::class);

        // Admin rejects, participant re-uploads, admin verifies.
        $this->actingAs(User::first());
        Livewire::test(Resources\Invoices\Pages\ManageInvoices::class)
            ->callTableAction('reject', $invoice, ['reason' => 'Nominal kurang'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->get(route('registrations.show', $registration->code))->assertSee('Nominal kurang');

        $this->post(route('registrations.proof', $registration->code), ['proof' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf')]);
        Livewire::test(Resources\Invoices\Pages\ManageInvoices::class)
            ->callTableAction('verify', $invoice->fresh());

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->receipt_number);
        $this->assertSame('paid', $registration->fresh()->payment_status);
        Mail::assertSent(\App\Mail\PaymentVerified::class);
        $this->get(route('registrations.receipt', $registration->code))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Paid invoices no longer accept proofs.
        $this->post(route('registrations.proof', $registration->code), ['proof' => UploadedFile::fake()->image('lagi.jpg')])->assertForbidden();
    }

    public function test_certificates_are_numbered_and_downloadable(): void
    {
        $registration = Registration::where('status', 'confirmed')->firstOrFail();
        $registration->invoice->markPaid(notify: false);
        $registration->update(['status' => 'attended']);

        $this->assertTrue($registration->fresh()->issueCertificate());
        $registration->refresh();
        $this->assertMatchesRegularExpression('#^\d{4}/PD-SRT/[IVX]+/\d{4}$#', $registration->certificate_number);
        $this->assertFalse($registration->issueCertificate(), 'Issuing twice must keep the first number.');

        $this->get('/sertifikat?kode='.urlencode($registration->certificate_number))->assertSee($registration->certificate_download_url);
        $this->get(route('certificates.download', $registration->code))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Unpaid participants cannot download until payment is verified.
        $unpaid = Registration::where('payment_status', 'unpaid')->where('status', '!=', 'cancelled')->firstOrFail();
        $unpaid->update(['status' => 'attended']);
        $unpaid->issueCertificate();
        $this->get(route('certificates.download', $unpaid->code))->assertNotFound();
        $this->actingAs(User::first())->get(route('certificates.download', ['code' => $unpaid->code, 'preview' => 1]))->assertOk();
    }

    public function test_schedule_2027_is_seeded_from_pdf(): void
    {
        $this->assertSame(55, ScheduleDate::whereYear('start_date', 2027)->count());
        $this->assertSame(14, Venue::count());
        $this->assertSame(13, Venue::distinct()->count('city'));
        $slot = ScheduleDate::whereDate('start_date', '2027-01-07')->firstOrFail();
        $this->assertSame('2027-01-08', $slot->end_date->toDateString());

        $this->get('/jadwal')->assertOk()->assertSee('Jadwal Bimtek 2027')->assertSee('Swiss-Belinn Panakkukang Makassar')->assertSee('07 – 08 Januari 2027');
        $this->get('/')->assertOk()->assertSee('Lihat jadwal 2027 (55 tanggal, 13 kota)')->assertDontSee('Mulai Rp');
    }

    public function test_removed_pages_redirect_and_registration_goes_to_whatsapp(): void
    {
        $topic = Topic::first();

        $this->get('/daftar')->assertRedirectContains('https://wa.me/');
        $this->get('/in-house-training')->assertStatus(301)->assertRedirect('/kontak');
        $this->get('/berita?kategori=artikel')->assertStatus(301)->assertRedirect('/materi-bimtek?kategori=artikel');
        $this->get('/berita/'.Post::first()->slug)->assertStatus(301)->assertRedirect(route('posts.show', Post::first(), false));
        $this->get('/halaman/tentang-kami')->assertStatus(301)->assertRedirect(route('about'));
        $this->get('/tema')->assertStatus(301)->assertRedirect('/portofolio');

        // Topic detail pages are gone: old links open the Materi Bimtek of the topic's category.
        $this->get('/tema/'.$topic->slug)->assertStatus(301)
            ->assertRedirect(route('posts.index', ['kategori' => $topic->category->slug]));
        $this->get('/tema/tema-yang-sudah-dihapus')->assertStatus(301)->assertRedirect(route('posts.index'));

        // Daftar buttons open a WhatsApp chat; no link to the old form is left.
        $this->get('/')->assertOk()
            ->assertSee(e(daftar_link()), false)
            ->assertDontSee(url('/daftar').'"', false)
            ->assertDontSee(url('/tema/'), false)
            ->assertDontSee('x-data="{ menu: false }"', false); // no category dropdown in the header
        $this->get('/')->assertOk()->assertSee('Materi Bimtek')->assertSee('Tentang Kami')->assertDontSee('/in-house-training', false);
        $this->get('/tentang-kami')->assertOk()->assertSee('Tentang '.setting('site_name'));

        // Portfolio: classes already held (not upcoming ones) and client logos; Portofolio replaces Tema in the menu.
        $done = Training::published()->whereDate('end_date', '<', today())->orderByDesc('start_date')->first();
        $upcoming = Training::published()->whereDate('start_date', '>', today())->whereNull('schedule_date_id')->first();
        $page = $this->get('/portofolio')->assertOk()->assertSee('Kegiatan terlaksana')->assertSee($done->title)
            ->assertSee(\App\Models\Partner::active()->first()->name);
        if ($upcoming) {
            $page->assertDontSee($upcoming->title);
        }
        $this->get('/')->assertSee(route('portfolio'), false)->assertDontSee('>Tema Bimtek</a>', false);
    }

    public function test_bimtek_training_categories_menu_and_merge(): void
    {
        $categories = \App\Models\Category::active()->pluck('name')->all();
        $this->assertSame(\App\Models\Category::DEFAULTS, $categories);

        // The home page lists every category, each opening its Materi Bimtek; one without materi offers to ask the admin.
        $home = $this->get('/')->assertOk()->assertSee('Pilih Kategori Bimtek &amp; Training', false)->assertSee('Tanya admin');
        foreach (\App\Models\Category::active()->get() as $c) {
            $home->assertSee(e(route('posts.index', ['kategori' => $c->slug])), false);
        }

        // An older category that already has a namesake is merged: its topics move, the old one goes.
        $old = \App\Models\Category::create(['name' => 'Kesehatan']);
        $topic = Topic::first();
        $topic->update(['category_id' => $old->id]);
        \App\Models\Category::syncDefaults();
        $this->assertModelMissing($old);
        $this->assertSame('Bimtek Kesehatan', $topic->fresh()->category->name);
    }

    public function test_materi_bimtek_uses_program_categories(): void
    {
        $keuangan = \App\Models\Category::where('name', 'Bimtek Keuangan')->firstOrFail();
        $post = Post::published()->first();
        $post->update(['category_id' => $keuangan->id]);

        // Filters list only categories with published material, and filter by the category slug.
        $this->get('/materi-bimtek')->assertOk()->assertSee(route('posts.index', ['kategori' => 'bimtek-keuangan']), false)
            ->assertDontSee(route('posts.index', ['kategori' => 'bimtek-satpol-pp']), false);
        $this->get('/materi-bimtek?kategori=bimtek-keuangan')->assertOk()->assertSee($post->title);
        $this->get(route('posts.show', $post))->assertOk()->assertSee('Bimtek Keuangan');

        // The admin form picks from the same categories.
        $this->actingAs(User::where('role', User::ROLE_SUPER_ADMIN)->first());
        Livewire::test(Resources\Posts\Pages\EditPost::class, ['record' => $post->getRouteKey()])
            ->assertFormSet(['category_id' => $keuangan->id])
            ->fillForm(['category_id' => \App\Models\Category::where('name', 'Bimtek Kearsipan')->value('id')])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Bimtek Kearsipan', $post->fresh()->category->name);
    }

    public function test_favicon_is_served_at_root_urls_in_google_sizes(): void
    {
        Storage::fake('public');

        // No upload yet: the bundled SVG.
        $this->get('/favicon.ico')->assertOk()->assertHeader('content-type', 'image/svg+xml');

        // An uploaded 331x331 icon is resized to squares that are multiples of 48 (as Google asks).
        Storage::disk('public')->put('settings/icon.png', UploadedFile::fake()->image('icon.png', 331, 331)->getContent());
        \App\Models\Setting::setMany(['favicon' => 'settings/icon.png']);

        foreach (['/favicon.ico' => 48, '/favicon-96x96.png' => 96, '/favicon-192x192.png' => 192, '/apple-touch-icon.png' => 180] as $url => $size) {
            $png = $this->get($url)->assertOk()->assertHeader('content-type', 'image/png')->getContent();
            $this->assertSame([$size, $size], array_slice(getimagesizefromstring($png), 0, 2), $url);
        }
        $ico = public_path('favicon.ico');
        $before = is_file($ico) ? file_get_contents($ico) : null;
        try {
            @unlink($ico);
            $this->get('/')->assertSee('<link rel="icon" href="'.url('favicon.ico').'?v=', false)
                ->assertSee(url('apple-touch-icon.png'), false);

            // The web server serves *.ico itself, so a page view writes the real 48px file.
            $this->assertFileExists($ico);
            $this->assertSame([48, 48], array_slice(getimagesize($ico), 0, 2));
        } finally {
            $before === null ? @unlink($ico) : file_put_contents($ico, $before);
        }
    }

    public function test_home_page_tidy_up(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('settings/logo.png', UploadedFile::fake()->image('logo.png', 200, 60)->getContent());
        \App\Models\Setting::setMany(['logo' => 'settings/logo.png', 'phone' => '6285111046439']);

        $html = $this->get('/')->assertOk()
            // Phone written the way people read it; the uploaded logo in the header and the footer.
            ->assertSee('0851-1104-6439')->assertDontSee('6285111046439')
            ->assertSee('Jadwal 2027')->assertSee('Kategori bimtek')
            ->getContent();
        $this->assertSame(2, substr_count($html, storage_url('settings/logo.png')));

        // Logo heights are set in the admin (clamped to a sensible range).
        \App\Models\Setting::setMany(['logo_height' => '56', 'logo_height_footer' => '500']);
        $this->get('/')->assertSee('--logo-h: 56px', false)->assertSee('--logo-h: 120px', false);

        // Materi Bimtek on the home page uses the 4:3 thumbnail cards.
        $posts = substr($html, strpos($html, 'id="posts"'));
        $this->assertStringContainsString('aspect-[4/3]', $posts);

        $this->assertSame('0812-3456-7890', phone_display('+6281234567890'));
        $this->assertSame('(021) 555-1234', phone_display('(021) 555-1234'));
    }

    public function test_post_thumbnail_upload_keeps_the_form_working(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('role', User::ROLE_SUPER_ADMIN)->first());

        // The SEO score re-renders on every change; a fresh upload used to crash it and leave the upload "loading".
        Livewire::test(Resources\Posts\Pages\CreatePost::class)
            ->set('data.title', 'Materi Uji Gambar')
            ->set('data.thumbnail', [UploadedFile::fake()->image('foto.jpg', 1200, 600)])
            ->assertOk()
            ->call('create')
            ->assertHasNoFormErrors();

        $post = Post::where('title', 'Materi Uji Gambar')->firstOrFail();
        $this->assertNotNull($post->thumbnail);
        Storage::disk('public')->assertExists($post->thumbnail);
    }

    public function test_class_registration_without_price(): void
    {
        Mail::fake();
        $topic = Topic::first();
        $date = ScheduleDate::open()->first();
        $venue = Venue::where('city', 'Makassar')->firstOrFail();

        $payload = [
            'topic' => (string) $topic->id,
            'schedule_date_id' => $date->id,
            'venue_id' => $venue->id,
            'institution' => 'Dinas Terbuka',
            'participants' => [
                ['name' => 'Kontak Terbuka', 'email' => 'terbuka@example.com', 'phone' => '081234567890'],
                ['name' => 'Rekan Terbuka'],
            ],
            'agree' => '1',
        ];
        // The class an admin forms after the WhatsApp chat (topic + date + hotel).
        $class = Training::forSelection($topic, $date, $venue);
        $this->post(route('registrations.store', $class), $payload)->assertSessionHasNoErrors();

        $invoice = Invoice::where('institution', 'Dinas Terbuka')->firstOrFail();
        $training = $invoice->training;
        $this->assertSame($topic->id, $training->topic_id);
        $this->assertSame($date->id, $training->schedule_date_id);
        $this->assertSame('Makassar', $training->city);
        $this->assertSame('published', $training->status);
        $this->assertSame(0, $invoice->amount);
        $this->assertFalse($invoice->can_upload_proof);

        $code = $invoice->public_code;
        $this->get(route('registrations.show', $code))->assertOk()->assertSee('Menunggu informasi biaya')->assertDontSee('Kirim Bukti Pembayaran');

        // A second institution choosing the same combination joins the same class.
        $this->post(route('registrations.store', $class), array_merge($payload, ['institution' => 'Dinas Kedua', 'participants' => [['name' => 'B', 'email' => 'b@example.com', 'phone' => '081234567891']]]));
        $this->assertSame($training->id, Invoice::where('institution', 'Dinas Kedua')->value('training_id'));

        // Admin sets the price after the WhatsApp follow-up → invoice + upload become available.
        $this->actingAs(User::first());
        Livewire::test(Resources\Invoices\Pages\ManageInvoices::class)
            ->callTableAction('set_price', $invoice, ['package' => 'Fullboard', 'price' => 4500000, 'notify' => true])
            ->assertHasNoTableActionErrors();
        $invoice->refresh();
        $this->assertSame(9000000, $invoice->amount);
        $this->assertTrue($invoice->can_upload_proof);
        Mail::assertSent(\App\Mail\InvoiceReady::class);
        $this->get(route('registrations.show', $code))->assertSee('Rp 9.000.000')->assertSee('Kirim Bukti Pembayaran');
    }

    public function test_terbilang_helper(): void
    {
        $this->assertSame('satu juta lima ratus ribu', terbilang(1500000));
        $this->assertSame('dua belas juta tiga ratus empat puluh lima ribu enam ratus tujuh puluh delapan', terbilang(12345678));
        $this->assertSame('seribu seratus sebelas', terbilang(1111));
    }

    public function test_contact_form_stores(): void
    {
        $this->post('/kontak', ['name' => 'A', 'email' => 'a@example.com', 'subject' => 'Tanya', 'message' => 'Halo'])->assertSessionHas('success');

        $this->assertDatabaseCount('contact_messages', 1);
    }

    public function test_admin_pages_and_widgets_render(): void
    {
        $admin = User::where('role', User::ROLE_SUPER_ADMIN)->first();
        $this->actingAs($admin);

        $training = Training::first();
        $urls = [
            '/admin',
            Resources\Trainings\TrainingResource::getUrl('index'),
            Resources\Trainings\TrainingResource::getUrl('create'),
            Resources\Trainings\TrainingResource::getUrl('edit', ['record' => $training]),
            Resources\Registrations\RegistrationResource::getUrl('index'),
            Resources\Registrations\RegistrationResource::getUrl('edit', ['record' => Registration::first()]),
            Resources\Invoices\InvoiceResource::getUrl('index'),
            Resources\Topics\TopicResource::getUrl('index'),
            Resources\ScheduleDates\ScheduleDateResource::getUrl('index'),
            Resources\Venues\VenueResource::getUrl('index'),
            Resources\Posts\PostResource::getUrl('index'),
            Resources\Posts\PostResource::getUrl('create'),
            Resources\Posts\PostResource::getUrl('edit', ['record' => Post::first()]),
            Resources\Categories\CategoryResource::getUrl('index'),
            Resources\Galleries\GalleryResource::getUrl('index'),
            Resources\Testimonials\TestimonialResource::getUrl('index'),
            Resources\Partners\PartnerResource::getUrl('index'),
            Resources\Faqs\FaqResource::getUrl('index'),
            Resources\Pages\PageResource::getUrl('index'),
            Resources\ContactMessages\ContactMessageResource::getUrl('index'),
            Resources\Users\UserResource::getUrl('index'),
            Settings::getUrl(),
        ];
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        foreach ([Widgets\StatsOverview::class, Widgets\RegistrationsChart::class, Widgets\UpcomingTrainings::class, Widgets\LatestRegistrations::class] as $widget) {
            Livewire::test($widget)->assertOk();
        }

        Livewire::test(Resources\Trainings\Pages\EditTraining::class, ['record' => $training->getRouteKey()])->assertOk();
        Livewire::test(Resources\Trainings\RelationManagers\RegistrationsRelationManager::class, [
            'ownerRecord' => $training, 'pageClass' => Resources\Trainings\Pages\EditTraining::class,
        ])->loadTable()->assertCanSeeTableRecords($training->registrations()->latest()->take(5)->get());
    }

    public function test_admin_list_tabs_filter_records(): void
    {
        $this->actingAs(User::first());

        $pending = Registration::where('status', 'pending')->latest()->take(5)->get();
        $attended = Registration::where('status', 'attended')->take(5)->get();

        Livewire::test(Resources\Registrations\Pages\ListRegistrations::class, ['activeTab' => 'pending'])
            ->loadTable()
            ->assertCanSeeTableRecords($pending)
            ->assertCanNotSeeTableRecords($attended);

        $past = Training::whereDate('end_date', '<', today())->get();
        Livewire::test(Resources\Trainings\Pages\ListTrainings::class, ['activeTab' => 'upcoming'])
            ->loadTable()
            ->assertCanSeeTableRecords(Training::whereDate('end_date', '>=', today())->orderByDesc('start_date')->take(5)->get())
            ->assertCanNotSeeTableRecords($past);
    }

    public function test_admin_can_export_registrations(): void
    {
        $this->actingAs(User::first());

        Livewire::test(Resources\Registrations\Pages\ListRegistrations::class)
            ->callAction('export')
            ->assertFileDownloaded();
    }

    public function test_settings_can_be_saved(): void
    {
        $this->actingAs(User::first());

        Livewire::test(Settings::class)
            ->fillForm(['site_name' => 'Prima Diklat Baru', 'whatsapp' => '6281111111111'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Prima Diklat Baru', setting('site_name'));
    }

    public function test_homepage_shows_legal_and_contacts_from_settings(): void
    {
        $this->get('/')->assertOk()->assertSee('Pilih Kategori Bimtek')
            ->assertDontSee('PT Prima Diklat Uji')
            ->assertDontSee('Alumni peserta'); // no fabricated numbers by default

        $this->actingAs(User::first());
        Livewire::test(Settings::class)
            ->fillForm([
                'legal_name' => 'PT Prima Diklat Uji',
                'legal_npwp' => '01.234.567.8-901.000',
                'legal_other' => "Akreditasi LKPP: No. 12/2026\nTerdaftar di e-Katalog",
                'contacts' => [['name' => 'Rina Lestari', 'role' => 'Admin Pendaftaran', 'whatsapp' => '6281299990000']],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->get('/')->assertOk()
            ->assertSee('Lembaga Resmi, Dipercaya Instansi')
            ->assertSee('PT Prima Diklat Uji')
            ->assertSee('Akreditasi LKPP')
            ->assertSee('Terdaftar di e-Katalog')
            ->assertSee('Rina Lestari')
            ->assertSee('wa.me/6281299990000', false);

        // Settings page re-opens with the stored contacts.
        $this->assertSame('Rina Lestari', \App\Models\Setting::contacts()[0]['name']);
        Livewire::test(Settings::class)->assertOk();
    }

    public function test_admin_controls_homepage_layout(): void
    {
        $this->actingAs(User::first());
        $sections = collect(\App\Models\Setting::homeSections())->keyBy('key');

        // Hide testimonials, move news to the top, retitle topics, change colour.
        $layout = collect(['posts', 'topics', 'trust', 'testimonials', 'contacts'])->map(fn ($key) => array_merge(
            collect($sections[$key])->except('label')->all(),
            match ($key) {
                'testimonials' => ['enabled' => false],
                'topics' => ['title' => 'Katalog Bimtek Pilihan', 'eyebrow' => '', 'limit' => 2],
                default => [],
            },
        ))->all();

        Livewire::test(Settings::class)
            ->fillForm(['home_sections' => $layout, 'brand_color' => 'green', 'stat_alumni' => '1250'])
            ->call('save')
            ->assertHasNoFormErrors();

        $html = $this->get('/')->assertOk()
            ->assertSee('Katalog Bimtek Pilihan')
            ->assertDontSee('Apa Kata Alumni Peserta')
            ->assertSee('1.250+')
            ->assertSee('--color-brand-600:#15803d', false)
            ->getContent();

        $this->assertLessThan(strpos($html, 'id="topics"'), strpos($html, 'id="posts"'), 'News should render before topics.');
        // The limit is how many categories show before "Semua kategori"; the rest are rendered hidden (x-cloak).
        $topicsHtml = substr($html, strpos($html, 'id="topics"'), strpos($html, 'id="trust"') - strpos($html, 'id="topics"'));
        $links = preg_match_all('/<a href="[^"]*materi-bimtek\?kategori=[^"]*"/', $topicsHtml);
        $this->assertSame(\App\Models\Category::active()->count(), $links);
        $this->assertSame($links - 2, preg_match_all('/<a href="[^"]*materi-bimtek\?kategori=[^"]*"\s+x-show="all" x-cloak/', $topicsHtml));

        // Materi Bimtek: 8 posts (4x2), image and title only.
        $postsHtml = substr($html, strpos($html, 'id="posts"'), strpos($html, 'id="topics"') - strpos($html, 'id="posts"'));
        $this->assertSame(min(8, Post::published()->count()), substr_count($postsHtml, '<article'));
        $this->assertStringNotContainsString(e(Post::published()->first()->summary), $postsHtml);

        // Settings page re-opens with the saved order.
        Livewire::test(Settings::class)->assertOk();
        $this->assertSame('posts', \App\Models\Setting::homeSections()[0]['key']);
    }

    public function test_article_seo_meta_schema_and_redirects(): void
    {
        $this->actingAs(User::first());
        $post = Post::published()->first();

        Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => $post->getRouteKey()])
            ->assertSee('Pratinjau di Google')
            ->fillForm([
                'meta_title' => 'Aturan Baru Keuangan Daerah 2027',
                'meta_description' => 'Ringkasan perubahan aturan pengelolaan keuangan daerah 2027 dan dampaknya bagi OPD.',
                'image_alt' => 'Suasana sosialisasi aturan keuangan daerah',
                'slug' => 'aturan-baru-keuangan-daerah-2027',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $oldSlug = $post->slug;
        $post->refresh();
        $html = $this->get(route('posts.show', $post))->assertOk()
            ->assertSee('<title>Aturan Baru Keuangan Daerah 2027 | ', false)
            ->assertSee('Ringkasan perubahan aturan pengelolaan keuangan daerah 2027', false)
            ->assertSee('article:published_time', false)
            ->assertDontSee('name="robots"', false)
            ->getContent();

        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $schema = json_decode($m[1] ?? '', true);
        $this->assertContains($schema['@type'] ?? null, ['Article', 'NewsArticle']);
        $this->assertSame('Aturan Baru Keuangan Daerah 2027', $schema['headline']);
        $this->assertNotEmpty($schema['datePublished']);
        $this->assertSame(route('posts.show', $post), $schema['mainEntityOfPage']['@id']);

        // Old URL now answers 301 to the new one, query string kept.
        $this->get('/materi-bimtek/'.$oldSlug.'?utm_source=wa')->assertStatus(301)->assertRedirect('/materi-bimtek/aturan-baru-keuangan-daerah-2027?utm_source=wa');
        $this->assertSame(1, \App\Models\Redirect::first()->hits);
        $this->get('/materi-bimtek/tidak-pernah-ada')->assertNotFound();

        // Renaming again keeps a single hop from the oldest URL.
        $post->update(['slug' => 'aturan-keuangan-daerah-2027']);
        $this->get('/materi-bimtek/'.$oldSlug)->assertRedirect('/materi-bimtek/aturan-keuangan-daerah-2027');

        // noindex: robots meta and removed from sitemap.
        $post->update(['noindex' => true]);
        $this->get(route('posts.show', $post))->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('aturan-keuangan-daerah-2027');

        // Absolute sitemap URL in robots.txt; private pages blocked; default share image exists.
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'))->assertSee('Disallow: /pendaftaran/');
        Storage::fake('public');
        $this->get('/og-image.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/')->assertSee('<meta property="og:image" content="'.route('og.default').'">', false);
    }

    public function test_seo_analyzer_scores_articles(): void
    {
        $sentence = 'Penyusunan laporan keuangan daerah harus tertib dan tepat waktu agar opini BPK tetap baik. ';
        $filler = str_repeat('Bendahara perlu memahami alur penatausahaan secara rinci setiap bulan. ', 8);
        $content = '<p>'.$sentence.$filler.'</p>'
            .'<h2>Tahapan laporan keuangan daerah</h2><p>'.$filler.'</p>'
            .'<h2>Kesalahan umum bendahara</h2><p>'.$filler.' Ikuti <a href="/tema">bimtek terkait</a>.</p>'
            .'<h2>Persiapan audit</h2><p>'.$filler.'</p><p>'.$sentence.'</p>';

        $good = (new \App\Support\SeoAnalyzer([
            'title' => 'Laporan Keuangan Daerah: Panduan Lengkap Bendahara 2027',
            'meta_title' => null,
            'meta_description' => 'Panduan menyusun laporan keuangan daerah yang tertib dan tepat waktu, lengkap dengan tahapan dan kesalahan umum bendahara.',
            'slug' => 'laporan-keuangan-daerah-panduan-bendahara',
            'content' => $content,
            'focus_keyword' => 'Laporan Keuangan Daerah',
            'thumbnail' => 'posts/a.jpg',
            'image_alt' => 'Bendahara menyusun laporan keuangan',
        ]))->analyze();
        $this->assertGreaterThanOrEqual(80, $good['score'], collect($good['checks'])->where('status', '!=', 'good')->pluck('label')->join('; '));
        $this->assertSame('good', $good['level']);

        $empty = (new \App\Support\SeoAnalyzer(['title' => 'Info', 'content' => '<p>Singkat.</p>']))->analyze();
        $this->assertLessThan(50, $empty['score']);
        $this->assertContains('Kata kunci utama belum diisi', array_column($empty['checks'], 'label'));

        // Keyword stuffing is penalised.
        $stuffed = (new \App\Support\SeoAnalyzer(['title' => 'x', 'focus_keyword' => 'bimtek', 'content' => '<p>'.str_repeat('bimtek murah ', 50).'</p>']))->analyze();
        $this->assertContains('bad', array_column(array_filter($stuffed['checks'], fn ($c) => str_starts_with($c['label'], 'Kata kunci berlebihan')), 'status'));

        // Comma-separated keywords: first is the main keyword, the rest are supporting.
        $this->assertSame(['laporan keuangan daerah', 'bimtek', 'sipd'], \App\Support\SeoAnalyzer::keywords(' Laporan  Keuangan Daerah, Bimtek; SIPD , ,bimtek'));
        $multi = (new \App\Support\SeoAnalyzer([
            'title' => 'Laporan Keuangan Daerah untuk Bendahara',
            'focus_keyword' => 'Laporan Keuangan Daerah, bendahara, Keuangna',
            'content' => $content,
        ]))->analyze();
        $groups = array_column($multi['checks'], 'group');
        $this->assertContains('Kata kunci utama: laporan keuangan daerah', $groups);
        $supporting = collect($multi['checks'])->firstWhere('group', 'Kata kunci pendukung');
        $this->assertSame('ok', $supporting['status']);
        $this->assertSame('Kata kunci pendukung muncul di artikel: 1 dari 2', $supporting['label']);
        $this->assertStringContainsString('"keuangna"', $supporting['hint']);

        // Admin form and list show the score.
        $this->actingAs(User::first());
        Livewire::test(\App\Filament\Resources\Posts\Pages\EditPost::class, ['record' => Post::first()->getRouteKey()])
            ->assertSee('Skor SEO')
            ->fillForm(['focus_keyword' => 'keuangan daerah'])
            ->assertSee('Kata kunci ada di judul SEO')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('keuangan daerah', Post::first()->focus_keyword);
        Livewire::test(\App\Filament\Resources\Posts\Pages\ListPosts::class)->loadTable()->assertSee('Skor SEO');
    }

    public function test_role_boundaries_for_participant_data_classes_and_super_admin(): void
    {
        $editor = User::create(['name' => 'Ed', 'email' => 'ed2@example.com', 'password' => 'password', 'role' => User::ROLE_EDITOR]);
        $registrar = User::create(['name' => 'Reg', 'email' => 'reg@example.com', 'password' => 'password', 'role' => User::ROLE_REGISTRAR]);
        $training = Training::has('registrations')->first();
        $participant = $training->registrations()->first();

        // Editor: no participant names or finance on the dashboard / class page.
        $this->actingAs($editor);
        $this->assertFalse(Widgets\LatestRegistrations::canView());
        Livewire::test(Widgets\StatsOverview::class)->assertDontSee('Pemasukan')->assertDontSee('Menunggu verifikasi');
        $this->assertFalse(Resources\Trainings\RelationManagers\RegistrationsRelationManager::canViewForRecord($training, Resources\Trainings\Pages\EditTraining::class));
        $this->get(Resources\Trainings\TrainingResource::getUrl('edit', ['record' => $training]))->assertOk();

        // Registrar: can open classes read-only and see participants, cannot edit or create.
        $this->flushSession(); // AuthenticateSession ties a session to one user
        $this->actingAs($registrar);
        $this->assertTrue(Widgets\LatestRegistrations::canView());
        Livewire::test(Widgets\StatsOverview::class)->assertSee('Pemasukan');
        $this->get(Resources\Trainings\TrainingResource::getUrl('index'))->assertOk();
        $this->get(Resources\Trainings\TrainingResource::getUrl('view', ['record' => $training]))->assertOk();
        $this->assertTrue(Resources\Trainings\RelationManagers\RegistrationsRelationManager::canViewForRecord($training, Resources\Trainings\Pages\ViewTraining::class));
        Livewire::test(Resources\Trainings\RelationManagers\RegistrationsRelationManager::class, ['ownerRecord' => $training, 'pageClass' => Resources\Trainings\Pages\ViewTraining::class])
            ->loadTable()->searchTable($participant->name)->assertCanSeeTableRecords([$participant]);
        $this->get(Resources\Trainings\TrainingResource::getUrl('edit', ['record' => $training]))->assertForbidden();
        $this->get(Resources\Trainings\TrainingResource::getUrl('create'))->assertForbidden();

        // Registrar confirms a class formed from a proposed topic.
        $proposal = Training::forSelection('Bimtek Usulan Pengadaan Darurat', ScheduleDate::open()->first(), Venue::first());
        $this->assertSame('draft', $proposal->status);
        Livewire::test(Resources\Trainings\Pages\ListTrainings::class)->loadTable()
            ->callTableAction('confirm_proposal', $proposal)->assertHasNoErrors();
        $this->assertSame('published', $proposal->fresh()->status);

        // Super admin cannot lock out the last super admin.
        $admin = User::where('role', User::ROLE_SUPER_ADMIN)->first();
        $this->flushSession();
        $this->actingAs($admin);
        Livewire::test(Resources\Users\Pages\ManageUsers::class)
            ->mountTableAction('edit', $admin)
            ->assertTableActionDataSet(['role' => User::ROLE_SUPER_ADMIN]);
        try {
            $admin->update(['role' => User::ROLE_EDITOR]);
            $this->fail('Last super admin was demoted.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame(User::ROLE_SUPER_ADMIN, $admin->fresh()->role);
        }
        $second = User::create(['name' => 'Super 2', 'email' => 'super2@example.com', 'password' => 'password', 'role' => User::ROLE_SUPER_ADMIN]);
        $admin->update(['role' => User::ROLE_EDITOR]); // allowed now that another super admin exists
        $this->assertSame(User::ROLE_EDITOR, $admin->fresh()->role);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $second->delete();
    }

    public function test_writer_role_drafts_only_own_articles(): void
    {
        $writer = User::create(['name' => 'Penulis', 'email' => 'penulis@example.com', 'password' => 'password', 'role' => User::ROLE_WRITER]);
        $editor = User::create(['name' => 'Editor', 'email' => 'editor2@example.com', 'password' => 'password', 'role' => User::ROLE_EDITOR]);
        $othersPost = Post::first();

        $this->actingAs($writer);

        // Only the article menu; nothing operational.
        $this->get(Resources\Posts\PostResource::getUrl('index'))->assertOk();
        $this->get(Resources\Posts\PostResource::getUrl('create'))->assertOk();
        foreach ([Resources\Trainings\TrainingResource::class, Resources\Registrations\RegistrationResource::class, Resources\Invoices\InvoiceResource::class, Resources\Topics\TopicResource::class, Resources\Pages\PageResource::class] as $resource) {
            $this->get($resource::getUrl('index'))->assertForbidden();
        }
        $this->get(\App\Filament\Pages\Settings::getUrl())->assertForbidden();
        $this->assertFalse(Widgets\StatsOverview::canView());
        $this->assertFalse(Widgets\RegistrationsChart::canView());
        $this->assertFalse(Widgets\UpcomingTrainings::canView());

        // Cannot open other people's articles; does not see them in the list.
        $this->get(Resources\Posts\PostResource::getUrl('edit', ['record' => $othersPost]))->assertNotFound();
        Livewire::test(Resources\Posts\Pages\ListPosts::class)->loadTable()->assertCanNotSeeTableRecords([$othersPost]);

        // Writes a draft: even if "publish" is forced, it stays unpublished.
        Livewire::test(Resources\Posts\Pages\CreatePost::class)
            ->fillForm(['title' => 'Catatan Lapangan Bimtek Keuangan Desa', 'slug' => 'catatan-lapangan-bimtek-keuangan-desa', 'category_id' => \App\Models\Category::where('name', 'Bimtek Keuangan')->value('id'), 'content' => '<p>Isi artikel.</p>'])
            ->call('create')->assertHasNoFormErrors();
        $draft = Post::where('slug', 'catatan-lapangan-bimtek-keuangan-desa')->firstOrFail();
        $this->assertSame($writer->id, $draft->user_id);
        $this->assertFalse($draft->is_published);
        $draft->update(['is_published' => true]);
        $this->assertFalse($draft->fresh()->is_published);
        $this->get(route('posts.show', $draft))->assertOk()->assertSee('Pratinjau draf'); // own preview
        $this->get(Resources\Posts\PostResource::getUrl('edit', ['record' => $draft]))->assertOk();
        $other = User::create(['name' => 'Penulis 2', 'email' => 'penulis2@example.com', 'password' => 'password', 'role' => User::ROLE_WRITER]);
        $this->actingAs($other)->get(route('posts.show', $draft))->assertNotFound();
        auth()->logout();
        $this->get(route('posts.show', $draft))->assertNotFound(); // guests never see drafts

        // Editor sees it in the review queue and publishes it.
        $this->flushSession();
        $this->actingAs($editor);
        $this->assertSame('1', Resources\Posts\PostResource::getNavigationBadge());
        $draft->update(['is_published' => true, 'published_at' => now()->subMinute()]);
        $this->assertTrue($draft->fresh()->is_published);
        $this->get(route('posts.show', $draft))->assertOk();

        // Once published, the writer can no longer change it.
        $this->flushSession();
        $this->actingAs($writer);
        $this->get(Resources\Posts\PostResource::getUrl('edit', ['record' => $draft->fresh()]))->assertForbidden();
    }

    public function test_editor_cannot_manage_users_or_settings(): void
    {
        $editor = User::create(['name' => 'Ed', 'email' => 'ed@example.com', 'password' => 'password', 'role' => User::ROLE_EDITOR]);
        $this->actingAs($editor);

        $this->get(Resources\Trainings\TrainingResource::getUrl('index'))->assertOk();
        $this->get(Resources\Users\UserResource::getUrl('index'))->assertForbidden();
        $this->get(Settings::getUrl())->assertForbidden();
        $this->get(Resources\Registrations\RegistrationResource::getUrl('index'))->assertForbidden();
    }

    public function test_inactive_user_cannot_access_panel(): void
    {
        $user = User::create(['name' => 'Off', 'email' => 'off@example.com', 'password' => 'password', 'role' => User::ROLE_EDITOR, 'is_active' => false]);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }
}
