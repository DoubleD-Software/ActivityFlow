<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\User;
use App\Models\Voter;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'admin'],
            ['password' => 'admin']
        );

        foreach ($this->activities() as $activity) {
            Activity::updateOrCreate(
                ['name' => $activity['name']],
                $activity
            );
        }

        foreach (['ABC234', 'DEF345', 'GHI456', 'JKL567', 'MNP672', 'QRS934'] as $code) {
            Voter::updateOrCreate(['code' => $code]);
        }
    }

    protected function activities(): array
    {
        return [
            [
                'name' => 'Climbing Park',
                'description' => 'Outdoor climbing activity with instructors.',
                'terms' => 'Participants need weather-appropriate clothing and closed shoes.',
                'template_description' => 'You have been assigned to the climbing park activity.',
                'template_terms' => 'Please bring weather-appropriate clothing and closed shoes.',
                'base_price' => 28,
                'operating_cost' => 24,
                'max_participants' => 24,
            ],
            [
                'name' => 'Museum Workshop',
                'description' => 'Guided museum visit followed by a practical workshop.',
                'terms' => 'Participants should bring a packed lunch.',
                'template_description' => 'You have been assigned to the museum workshop.',
                'template_terms' => 'Please bring a packed lunch.',
                'base_price' => 14,
                'operating_cost' => 10,
                'max_participants' => 30,
            ],
            [
                'name' => 'Sports Day',
                'description' => 'Team games and sports activities at the local sports center.',
                'terms' => 'Participants need sportswear and a water bottle.',
                'template_description' => 'You have been assigned to sports day.',
                'template_terms' => 'Please bring sportswear and a water bottle.',
                'base_price' => 8,
                'operating_cost' => 6,
                'max_participants' => 40,
            ],
        ];
    }
}
