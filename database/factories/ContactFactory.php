<?php

declare(strict_types=1);

namespace Laraplate\CRM\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Laraplate\CRM\Models\Contact;

/**
 * @extends Factory<Contact>
 */
final class ContactFactory extends Factory
{
    /**
     * @var class-string<Contact>
     */
    protected $model = Contact::class;

    /**
     * @return array<model-property<Contact>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->phoneNumber(),
        ];
    }
}
