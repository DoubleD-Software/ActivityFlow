<?php

namespace Database\Seeders;

use App\Enums\ActivityFieldType;
use App\Enums\PhaseEnum;
use App\Models\Activity;
use App\Models\Voter;
use App\Models\VoterActivityField;
use App\Models\VoterPriority;
use App\Settings\BankSettings;
use App\Settings\ContentSettings;
use App\Settings\GeneralSettings;
use App\Settings\RepresentativeSettings;
use App\Settings\TranslationsSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Fills an empty installation with a fictional event that is halfway through phase 1.
 * The matching names are in examples/demo_mappings.csv and are never stored on the server.
 */
class DemoSeeder extends Seeder
{
    protected const PRIORITY_COUNT = 3;

    // The first codes stay unused so that the voter flow can be tried out.
    protected const UNUSED_CODES = 8;

    public function run(): void
    {
        if (Voter::exists() || Activity::exists()) {
            $this->command?->error('Voters or activities already exist, refusing to add demo data.');

            return;
        }

        mt_srand(42);

        DB::transaction(function (): void {
            $this->seedSettings();
            $activities = $this->seedActivities();
            $this->seedVoters($activities);
        });
    }

    protected function seedSettings(): void
    {
        $general = app(GeneralSettings::class);
        $general->event_name = 'Summer Project Days';
        $general->phase = PhaseEnum::Phase1;
        $general->priority_count = self::PRIORITY_COUNT;
        $general->phase_1_end = now()->addDays(2);
        $general->phase_2_end = now()->addDays(16);
        $general->save();

        $content = app(ContentSettings::class);
        $content->general_terms = "Your choices are binding once submitted.\n"
            .'If an activity is full, you may be assigned to one of your other priorities.';
        $content->phase_1_generator = file_get_contents(base_path('examples/phase_1.typ'));
        $content->phase_2_generator = file_get_contents(base_path('examples/phase_2.typ'));
        $content->save();

        $representative = app(RepresentativeSettings::class);
        $representative->name = 'Example School';
        $representative->email = 'organizer@example.com';
        $representative->address = 'Example Street 1, 12345 Example Town';
        $representative->save();

        $bank = app(BankSettings::class);
        $bank->account_holder = 'Example School';
        $bank->save();

        $translations = app(TranslationsSettings::class);
        $translations->default_language = 'EN';
        $translations->save();
    }

    protected function seedActivities(): array
    {
        $activities = [];
        foreach ($this->activities() as $data) {
            $weight = $data['weight'];
            $fields = $data['fields'] ?? [];
            unset($data['weight'], $data['fields']);

            $activity = Activity::create($data);
            foreach ($fields as $label => $options) {
                $field = $activity->fields()->create([
                    'label' => $label,
                    'type' => ActivityFieldType::Select->value,
                    'required' => true,
                ]);
                foreach ($options as $option => $modifier) {
                    $field->options()->create(['label' => $option, 'price_modifier' => $modifier]);
                }
                $field->update(['default_value' => (string) $field->options()->value('id')]);
            }

            $activities[] = ['model' => $activity->load('fields.options'), 'weight' => $weight];
        }

        return $activities;
    }

    protected function seedVoters(array $activities): void
    {
        $lines = array_slice(file(base_path('examples/demo_mappings.csv'), FILE_IGNORE_NEW_LINES), 1);

        foreach ($lines as $index => $line) {
            $voter = Voter::create(['code' => str_getcsv($line, escape: '')[0]]);
            if ($index < self::UNUSED_CODES) {
                continue;
            }

            $voter->update(['voted_at' => now()->subMinutes(mt_rand(60, 12 * 24 * 60))]);
            foreach ($this->pickActivities($activities) as $priority => $activity) {
                $choice = VoterPriority::create([
                    'voter_id' => $voter->id,
                    'activity_id' => $activity->id,
                    'priority' => $priority,
                ]);
                foreach ($activity->fields as $field) {
                    VoterActivityField::create([
                        'priority_id' => $choice->id,
                        'activity_field_id' => $field->id,
                        'value' => (string) $field->options[mt_rand(0, $field->options->count() - 1)]->id,
                    ]);
                }
            }
        }
    }

    protected function pickActivities(array $pool): array
    {
        $picked = [];
        while (count($picked) < self::PRIORITY_COUNT) {
            $target = mt_rand(1, array_sum(array_column($pool, 'weight')));
            foreach ($pool as $key => $entry) {
                $target -= $entry['weight'];
                if ($target <= 0) {
                    $picked[] = $entry['model'];
                    unset($pool[$key]);
                    break;
                }
            }
        }

        return $picked;
    }

    protected function activities(): array
    {
        return [
            [
                'name' => 'Climbing Park',
                'description' => 'High ropes course in the forest with trained instructors.',
                'terms' => 'Closed shoes are required. Long hair has to be tied back.',
                'template_description' => 'You will spend the day on the high ropes course. We meet at 8:30 at the main entrance.',
                'template_terms' => 'Bring closed shoes, weatherproof clothing and a packed lunch.',
                'base_price' => 28,
                'operating_cost' => 24,
                'max_participants' => 18,
                'weight' => 9,
                'fields' => [
                    'Travel' => ['Shared bus' => 6, 'Own arrival' => 0],
                ],
            ],
            [
                'name' => 'Canoe Trip',
                'description' => 'Twelve kilometres down the river with a picnic halfway.',
                'terms' => 'Participants must be able to swim.',
                'template_description' => 'We paddle twelve kilometres down the river. We meet at 8:00 at the boat house.',
                'template_terms' => 'Bring a change of clothes, a towel and sun protection.',
                'base_price' => 24,
                'operating_cost' => 21,
                'max_participants' => 16,
                'weight' => 8,
                'fields' => [
                    'Boat' => ['Two-person canoe' => 0, 'Single kayak' => 5],
                    'Dry bag' => ['Bring my own' => 0, 'Rent one' => 2],
                ],
            ],
            [
                'name' => 'Baking Class',
                'description' => 'Bread, pastries and cake in a real bakery.',
                'terms' => 'Allergies have to be reported in advance.',
                'template_description' => 'You will bake bread and pastries at the town bakery. We meet at 7:30 at the back entrance.',
                'template_terms' => 'Bring an apron and a box for everything you want to take home.',
                'base_price' => 12,
                'operating_cost' => 11,
                'max_participants' => 12,
                'weight' => 5,
                'fields' => [
                    'Diet' => ['No restrictions' => 0, 'Vegetarian' => 0, 'Vegan' => 0],
                ],
            ],
            [
                'name' => 'Film Workshop',
                'description' => 'Write, shoot and cut a short film in a small team.',
                'template_description' => 'You will produce a short film in a small team. We meet at 9:00 in the media lab.',
                'template_terms' => 'Bring a charged phone if you want to use your own camera.',
                'base_price' => 10,
                'operating_cost' => 6,
                'max_participants' => 16,
                'weight' => 4,
            ],
            [
                'name' => 'Museum Workshop',
                'description' => 'Guided tour followed by a printmaking workshop.',
                'template_description' => 'A guided tour is followed by a printmaking workshop. We meet at 9:00 at the museum.',
                'template_terms' => 'Bring a packed lunch and clothes that may get dirty.',
                'base_price' => 14,
                'operating_cost' => 10,
                'max_participants' => 20,
                'weight' => 3,
            ],
            [
                'name' => 'Sports Day',
                'description' => 'Team games and tournaments at the sports centre.',
                'template_description' => 'Team games and tournaments all day. We meet at 8:30 at the sports centre.',
                'template_terms' => 'Bring sportswear, indoor shoes and a water bottle.',
                'base_price' => 8,
                'operating_cost' => 6,
                'max_participants' => 30,
                'weight' => 4,
            ],
        ];
    }
}
