<?php

use App\Models\EmailTemplate;
use App\Services\EmailNotificationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace hardcoded dummy approver names in seeded email templates with dynamic placeholders.
     */
    public function up(): void
    {
        if (!Schema::hasTable('email_templates')) {
            return;
        }

        $nextApproverGreetings = [
            'greeting' => 'Yth. {{next_approver_name}},',
            'greeting_translations' => [
                'en' => 'Dear {{next_approver_name}},',
                'zh' => '尊敬的 {{next_approver_name}}，',
                'ja' => '{{next_approver_name}} 様',
            ],
        ];

        foreach (['EML-03', 'EML-07', 'EML-09'] as $code) {
            $tpl = EmailTemplate::where('code', $code)->first();
            if ($tpl) {
                $tpl->update($nextApproverGreetings);
            }
        }

        $eml04 = EmailTemplate::where('code', 'EML-04')->first();
        if ($eml04) {
            $eml04->update([
                'body' => 'PO Anda telah disetujui final oleh **{{prev_approver_name}}**. Silakan cek lampiran untuk dokumen ber-QR Code.',
                'body_translations' => [
                    'en' => 'Your PO has been given final approval by **{{prev_approver_name}}**. Please check the attachment for the QR Code document.',
                    'zh' => '您的PO已获得 **{{prev_approver_name}}** 的最终批准。请查看附件中的二维码文件。',
                    'ja' => 'あなたのPOは **{{prev_approver_name}}** 様により最終承認されました。QRコード付き文書を添付ファイルでご確認ください。',
                ],
            ]);
        }

        // Sweep any custom/cloned templates still referencing the legacy dummy name
        $search = ['Bpk. Kromo Semitro', 'Bpk **Kromo Semitro**', 'Mr. Kromo Semitro', 'Kromo Semitro'];
        foreach (EmailTemplate::all() as $tpl) {
            $dirty = false;
            foreach (['greeting', 'body'] as $field) {
                $val = (string) $tpl->{$field};
                $placeholder = $field === 'greeting' ? '{{next_approver_name}}' : '{{prev_approver_name}}';
                $replaced = str_replace($search, $placeholder, $val);
                if ($replaced !== $val) {
                    $tpl->{$field} = $replaced;
                    $dirty = true;
                }
            }
            if ($dirty) {
                $tpl->save();
            }
        }

        app(EmailNotificationService::class)->clearTemplateCache();
    }

    /**
     * Reverse is a no-op to avoid restoring hardcoded personal dummy names.
     */
    public function down(): void
    {
        // Intentionally left empty (Zero Hardcoding Policy)
    }
};
