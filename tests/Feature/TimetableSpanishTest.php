<?php

namespace Tests\Feature;

use App\Enums\TimetableGenerationStatus;
use App\Models\Installation;
use App\Traits\FeatureTestTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The timetable generator and the standard Laravel messages are available in Spanish.
 */
class TimetableSpanishTest extends TestCase
{
    use FeatureTestTrait;
    use RefreshDatabase;

    /**
     * The files whose texts the generator owns.
     *
     * @return list<string>
     */
    private function translatedFiles(): array
    {
        return [
            ...glob(resource_path('views/livewire/timetable-*.blade.php')),
            resource_path('views/livewire/teacher-timetable-rules.blade.php'),
            ...glob(resource_path('views/pages/timetable/generator/*.blade.php')),
            ...glob(app_path('Livewire/Timetable*.php')),
            app_path('Livewire/TeacherTimetableRules.php'),
            ...glob(app_path('Services/Timetable/Generation/*.php')),
            app_path('Actions/Timetable/GenerateTimetables.php'),
            app_path('Actions/Timetable/ApplyGeneratedTimetables.php'),
            app_path('Enums/TeacherSelectionMode.php'),
            app_path('Enums/TimetableGenerationStatus.php'),
            app_path('Enums/TimetableBlockKind.php'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function spanish(): array
    {
        return json_decode((string) file_get_contents(lang_path('es.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_text_the_generator_translates_has_a_spanish_version(): void
    {
        $spanish = $this->spanish();
        $missing = [];

        foreach ($this->translatedFiles() as $file) {
            preg_match_all('/__\(\'((?:[^\'\\\\]|\\\\.)*)\'/', (string) file_get_contents($file), $matches);

            foreach ($matches[1] as $key) {
                if (!array_key_exists($key, $spanish)) {
                    $missing[$key] = basename($file);
                }
            }
        }

        $this->assertSame([], $missing, 'Add these texts to lang/es.json.');
    }

    public function test_every_literal_text_the_application_translates_has_a_spanish_version(): void
    {
        $spanish = $this->spanish();
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('resources/views'), \FilesystemIterator::SKIP_DOTS));
        $sources = [...iterator_to_array($files, false), ...glob(app_path('{*,*/*,*/*/*}.php'), GLOB_BRACE)];

        foreach ($sources as $file) {
            $path = (string) $file;

            if (!str_ends_with($path, '.php')) {
                continue;
            }

            preg_match_all('/__\(\'((?:[^\'\\\\]|\\\\.)*)\'(?=\s*[,)])/', (string) file_get_contents($path), $matches);

            foreach ($matches[1] as $key) {
                $literal = str_replace("\\'", "'", $key);

                if (!array_key_exists($literal, $spanish) && preg_match('/^[a-z_]+(\.[a-z_]+)+$/', $literal) !== 1) {
                    $missing[$literal] = str_replace(base_path().'/', '', $path);
                }
            }
        }

        $this->assertSame([], $missing, 'Add these texts to lang/es.json.');
    }

    public function test_the_menu_entries_of_the_generator_have_a_spanish_version(): void
    {
        $spanish = $this->spanish();

        foreach (['Generate timetables', 'School day', 'Teacher rules', 'Offering rules', 'Timetables', 'Dashboard'] as $text) {
            $this->assertArrayHasKey($text, $spanish);
        }
    }

    public function test_a_spanish_text_keeps_the_placeholders_of_its_english_key(): void
    {
        $placeholders = fn (string $text): array => collect(preg_match_all('/:[a-z_]+/i', $text, $found) ? $found[0] : [])->sort()->values()->all();

        foreach ($this->spanish() as $english => $spanish) {
            $this->assertSame($placeholders($english), $placeholders($spanish), $english);
        }
    }

    public function test_the_spanish_framework_files_have_the_keys_of_the_english_ones(): void
    {
        foreach (['auth', 'passwords', 'pagination', 'validation'] as $file) {
            $english = require lang_path("en/{$file}.php");
            $spanish = require lang_path("es/{$file}.php");

            $this->assertSame([], array_keys(array_diff_key($english, $spanish)), "lang/es/{$file}.php lacks keys of the English file.");
        }

        foreach (['between', 'gt', 'gte', 'lt', 'lte', 'max', 'min', 'size'] as $rule) {
            $this->assertEqualsCanonicalizing(
                array_keys((require lang_path('en/validation.php'))[$rule]),
                array_keys((require lang_path('es/validation.php'))[$rule]),
                $rule,
            );
        }
    }

    public function test_the_validation_message_comes_out_in_spanish(): void
    {
        app()->setLocale('es');

        $validator = validator(['name' => ''], ['name' => 'required']);

        $this->assertTrue($validator->fails());
        $this->assertSame('El campo nombre es obligatorio.', $validator->errors()->first('name'));
    }

    public function test_enum_labels_follow_the_language(): void
    {
        app()->setLocale('es');

        $this->assertSame('Borradores creados', TimetableGenerationStatus::Succeeded->label());
    }

    public function test_the_pages_and_the_menu_show_in_spanish(): void
    {
        $user = $this->authorized_user(['read timetable', 'generate timetable', 'manage timetable rules']);
        config(['app.locale' => 'es']);
        Installation::withoutGlobalScopes()->update(['locale' => 'es']);

        $user->get(route('timetable-generator.index'))
            ->assertOk()
            ->assertSee('Generar borradores')
            ->assertSee('Jornada escolar')
            ->assertSee('Reglas de docentes')
            ->assertDontSee('Generate drafts');

        $user->get(route('timetable-blocks.index'))->assertOk()->assertSee('Agregar el bloque');
    }
}
