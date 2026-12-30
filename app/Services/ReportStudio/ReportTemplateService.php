<?php

namespace App\Services\ReportStudio;

use App\Models\ReportStudioEvent;
use App\Models\ReportTemplate;
use App\Models\ReportTemplateVersion;
use App\Models\SchoolLevel;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Template lifecycle per module: materialise system designs, gallery,
 * quick personalization (free), advanced-editor saves (premium),
 * duplicate / version / restore / activate / archive. Activation is
 * refused for wrong-module templates and for premium templates without
 * entitlement. Issued reports are never touched by template changes —
 * they carry their own frozen design snapshot.
 */
class ReportTemplateService
{
    public function __construct(private readonly ReportEntitlementService $entitlements) {}

    /** Ensure the module's system templates exist as rows; return them. */
    public function ensureSystemTemplates(SchoolLevel $level): Collection
    {
        foreach (ReportTemplateCatalogue::forModule($level->code) as $entry) {
            $template = ReportTemplate::withoutGlobalScope('level_module')
                ->firstOrCreate(
                    ['school_level_id' => $level->id, 'system_key' => $entry['system_key']],
                    [
                        'module_code' => $entry['module_code'],
                        'name' => $entry['name'],
                        'description' => $entry['description'],
                        'tier' => $entry['tier'],
                        'status' => 'draft',
                        'is_system' => true,
                        'design' => ReportDesign::validate($entry['design']),
                        'version' => 1,
                    ]);
            if ($template->wasRecentlyCreated) {
                $this->recordVersion($template, null, 'System design');
            }
        }

        return ReportTemplate::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->orderByDesc('is_system')->orderBy('id')->get();
    }

    /** Active template, defaulting to the module's free system design. */
    public function activeTemplate(SchoolLevel $level): ReportTemplate
    {
        $templates = $this->ensureSystemTemplates($level);
        $active = $templates->firstWhere('status', 'active');
        if ($active) {
            return $active;
        }
        $free = $templates->first(fn ($t) => $t->is_system && $t->tier === 'free')
            ?? $templates->first();
        $free->update(['status' => 'active', 'activated_at' => now()]);

        return $free->fresh();
    }

    /**
     * Gallery: this module's templates (compatible) plus other modules'
     * system designs shown as incompatible previews that cannot activate.
     */
    public function gallery(SchoolLevel $level): array
    {
        $own = $this->ensureSystemTemplates($level);
        $active = $own->firstWhere('status', 'active');
        $items = $own->map(fn (ReportTemplate $t) => [
            'id' => $t->id, 'system_key' => $t->system_key, 'name' => $t->name,
            'description' => $t->description, 'tier' => $t->tier, 'status' => $t->status,
            'is_system' => (bool) $t->is_system, 'version' => $t->version,
            'module_code' => $t->module_code, 'compatible' => true,
            'is_active' => $active && $active->id === $t->id,
            'design' => $t->design, 'personalization' => $t->personalization,
            'orientation' => $t->design['page']['orientation'] ?? 'portrait',
            'page_size' => $t->design['page']['size'] ?? 'A4',
            'tags' => $t->system_key ? ReportTemplateCatalogue::tags($t->system_key)
                : ['classes' => 'Custom', 'report_type' => 'Custom design'],
        ])->all();
        foreach (ReportTemplateCatalogue::all() as $entry) {
            if ($entry['module_code'] === $level->code) {
                continue;
            }
            $items[] = [
                'id' => null, 'system_key' => $entry['system_key'], 'name' => $entry['name'],
                'description' => $entry['description'], 'tier' => $entry['tier'],
                'status' => 'incompatible', 'is_system' => true, 'version' => 1,
                'module_code' => $entry['module_code'], 'compatible' => false,
                'is_active' => false, 'design' => $entry['design'], 'personalization' => null,
                'orientation' => $entry['design']['page']['orientation'] ?? 'portrait',
                'page_size' => $entry['design']['page']['size'] ?? 'A4',
                'tags' => ReportTemplateCatalogue::tags($entry['system_key']),
            ];
        }

        return $items;
    }

    public function assertOwnModule(User $actor, ReportTemplate $template): SchoolLevel
    {
        $level = SchoolLevel::findOrFail($actor->school_level_id);
        if ((int) $template->school_level_id !== (int) $level->id
            || $template->module_code !== $level->code) {
            throw ValidationException::withMessages([
                'template' => 'This template belongs to another module and cannot be used here.',
            ]);
        }

        return $level;
    }

    /** Quick personalization — free for every template. Creates a version. */
    public function personalize(User $actor, ReportTemplate $template, array $input): ReportTemplate
    {
        $level = $this->assertOwnModule($actor, $template);
        $personalization = ReportDesign::validatePersonalization($input);

        return DB::transaction(function () use ($actor, $template, $personalization, $level) {
            $template->update([
                'personalization' => $personalization,
                'version' => $template->version + 1,
                'updated_by' => $actor->id,
            ]);
            $this->recordVersion($template->fresh(), $actor->id, 'Quick personalization');
            ReportStudioEvent::record($level->id, $actor->id, 'template.personalized',
                'report_template', $template->id, ['version' => $template->version]);

            return $template->fresh();
        });
    }

    /** Advanced structured-editor save — premium capability. */
    public function saveDesign(User $actor, ReportTemplate $template, array $design): ReportTemplate
    {
        $level = $this->assertOwnModule($actor, $template);
        if (! $this->entitlements->premium()) {
            throw ValidationException::withMessages([
                'design' => 'The advanced editor is a premium feature. Quick personalization remains available.',
            ]);
        }
        $clean = ReportDesign::validate($design, premiumAllowed: true);

        return DB::transaction(function () use ($actor, $template, $clean, $level) {
            $template->update([
                'design' => $clean,
                'version' => $template->version + 1,
                'updated_by' => $actor->id,
                'status' => $template->status === 'archived' ? 'draft' : $template->status,
            ]);
            $this->recordVersion($template->fresh(), $actor->id, 'Editor save');
            ReportStudioEvent::record($level->id, $actor->id, 'template.design_saved',
                'report_template', $template->id, ['version' => $template->version]);

            return $template->fresh();
        });
    }

    public function activate(User $actor, ReportTemplate $template): ReportTemplate
    {
        $level = $this->assertOwnModule($actor, $template);
        if ($template->status === 'archived') {
            throw ValidationException::withMessages([
                'template' => 'Archived templates must be restored before activation.']);
        }
        if ($template->isPremium() && ! $this->entitlements->premium()) {
            throw ValidationException::withMessages([
                'template' => 'This is a premium template. Your current plan includes the standard gallery.',
            ]);
        }
        // Design must still validate (mandatory components present).
        ReportDesign::validate($template->design, premiumAllowed: true);

        return DB::transaction(function () use ($actor, $template, $level) {
            ReportTemplate::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)
                ->where('status', 'active')
                ->update(['status' => 'draft']);
            $template->update(['status' => 'active', 'activated_at' => now(),
                'updated_by' => $actor->id]);
            ReportStudioEvent::record($level->id, $actor->id, 'template.activated',
                'report_template', $template->id, ['version' => $template->version]);

            return $template->fresh();
        });
    }

    /** Duplicate into a custom draft (premium: multiple/custom designs). */
    public function duplicate(User $actor, ReportTemplate $template, ?string $name = null): ReportTemplate
    {
        $level = $this->assertOwnModule($actor, $template);
        if (! $this->entitlements->premium()) {
            throw ValidationException::withMessages([
                'template' => 'Custom templates are a premium feature.']);
        }

        return DB::transaction(function () use ($actor, $template, $name, $level) {
            $copy = ReportTemplate::create([
                'school_level_id' => $level->id,
                'module_code' => $level->code,
                'system_key' => null,
                'name' => $name ?: $template->name.' (Copy)',
                'description' => $template->description,
                'tier' => $template->tier,
                'status' => 'draft',
                'is_system' => false,
                'parent_template_id' => $template->id,
                'design' => $template->design,
                'personalization' => $template->personalization,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->recordVersion($copy, $actor->id, 'Duplicated from '.$template->name);
            ReportStudioEvent::record($level->id, $actor->id, 'template.duplicated',
                'report_template', $copy->id, ['from' => $template->id]);

            return $copy;
        });
    }

    /** Restore a previous version, or the original system design. */
    public function restore(User $actor, ReportTemplate $template, ?int $version = null): ReportTemplate
    {
        $level = $this->assertOwnModule($actor, $template);
        if ($version !== null) {
            $row = ReportTemplateVersion::where('report_template_id', $template->id)
                ->where('version', $version)->first();
            if (! $row) {
                throw ValidationException::withMessages([
                    'version' => 'That template version does not exist.']);
            }
            $design = $row->design;
            $personalization = $row->personalization;
            $note = 'Restored version '.$version;
        } elseif ($template->system_key
            && ($entry = ReportTemplateCatalogue::find($template->system_key))) {
            $design = ReportDesign::validate($entry['design']);
            $personalization = null;
            $note = 'Restored original system design';
        } else {
            $first = ReportTemplateVersion::where('report_template_id', $template->id)
                ->orderBy('version')->first();
            if (! $first) {
                throw ValidationException::withMessages([
                    'version' => 'No earlier version to restore.']);
            }
            $design = $first->design;
            $personalization = $first->personalization;
            $note = 'Restored original design';
        }

        return DB::transaction(function () use ($actor, $template, $design, $personalization, $note, $level) {
            $template->update([
                'design' => $design,
                'personalization' => $personalization,
                'version' => $template->version + 1,
                'updated_by' => $actor->id,
                'status' => $template->status === 'archived' ? 'draft' : $template->status,
            ]);
            $this->recordVersion($template->fresh(), $actor->id, $note);
            ReportStudioEvent::record($level->id, $actor->id, 'template.restored',
                'report_template', $template->id, ['note' => $note]);

            return $template->fresh();
        });
    }

    public function archive(User $actor, ReportTemplate $template): ReportTemplate
    {
        $level = $this->assertOwnModule($actor, $template);
        if ($template->status === 'active') {
            throw ValidationException::withMessages([
                'template' => 'Activate another template before archiving the active one.']);
        }
        $template->update(['status' => 'archived', 'updated_by' => $actor->id]);
        ReportStudioEvent::record($level->id, $actor->id, 'template.archived',
            'report_template', $template->id);

        return $template->fresh();
    }

    private function recordVersion(ReportTemplate $template, ?int $actorId, string $note): void
    {
        ReportTemplateVersion::updateOrCreate(
            ['report_template_id' => $template->id, 'version' => $template->version],
            ['design' => $template->design, 'personalization' => $template->personalization,
                'note' => $note, 'created_by' => $actorId]);
    }
}
