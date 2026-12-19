<?php

namespace App\Livewire;

use App\Models\BasePrice;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\ServiceType;
use App\Models\TravelZone;
use App\Models\UnitType;
use App\Services\PricingEngine;
use App\Services\PricingResult;
use App\Support\Portal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

class InquiryForm extends Component
{
    use WithFileUploads;

    /** @var array<int, array{service_type_id:?string, unit_type_id:?string, horsepower:?string, quantity:int, brand:?string}> */
    public array $items = [];

    public ?string $travel_zone_id = null;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $problem = '';

    public ?string $preferred_date = null;

    public string $preferred_slot = 'morning';

    public string $promo_code = '';

    public array $photos = [];

    public ?string $submittedReference = null;

    public ?float $submittedTotal = null;

    public bool $submittedHasDiagnostic = false;

    public function mount(): void
    {
        $this->addItem();
        $this->preferred_date = today()->addDay()->toDateString();

        // Signed-in customers: fill in their details, and their units when booking again.
        if ($customer = Portal::customer()) {
            $this->name = $customer->name;
            $this->phone = $customer->phone;
            $this->email = (string) $customer->email;
            $this->address = (string) $customer->address;
            $this->travel_zone_id = $customer->travel_zone_id ? (string) $customer->travel_zone_id : null;

            $last = $customer->inquiries()->with('items')->latest()->first();
            $cleaning = ServiceType::active()->where('is_cleaning', true)->value('id');

            if (request()->boolean('repeat') && $last?->items->isNotEmpty()) {
                $this->items = $last->items->map(fn ($item) => [
                    'service_type_id' => (string) ($item->serviceType?->is_cleaning || ! $cleaning ? $item->service_type_id : $cleaning),
                    'unit_type_id' => (string) $item->unit_type_id,
                    'horsepower' => (string) (float) $item->horsepower,
                    'quantity' => $item->quantity,
                    'brand' => (string) $item->brand,
                ])->values()->all();
            }
        }
    }

    public function addItem(): void
    {
        if (count($this->items) >= 10) {
            return;
        }

        $this->items[] = [
            'service_type_id' => (string) (ServiceType::active()->value('id') ?? ''),
            'unit_type_id' => (string) (UnitType::active()->where('slug', 'split')->value('id') ?? UnitType::active()->value('id') ?? ''),
            'horsepower' => '1',
            'quantity' => 1,
            'brand' => '',
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    /** Keep the HP valid when service or unit type changes. */
    public function updatedItems(): void
    {
        foreach (array_keys($this->items) as $index) {
            $options = $this->horsepowerOptions($index);
            if ($options && ! in_array((float) $this->items[$index]['horsepower'], $options, false)) {
                $this->items[$index]['horsepower'] = (string) $options[0];
            }
        }
    }

    /** @return array<int, float> */
    public function horsepowerOptions(int $index): array
    {
        $item = $this->items[$index] ?? null;

        if (! $item || ! $item['service_type_id'] || ! $item['unit_type_id']) {
            return [];
        }

        return BasePrice::where('service_type_id', $item['service_type_id'])
            ->where('unit_type_id', $item['unit_type_id'])
            ->orderBy('horsepower')
            ->pluck('horsepower')
            ->map(fn ($hp) => (float) $hp)
            ->all();
    }

    #[Computed]
    public function estimate(): PricingResult
    {
        $customer = $this->phone ? Customer::where('phone', Customer::normalizePhone($this->phone))->first() : null;

        return app(PricingEngine::class)->estimate($this->items, $this->travel_zone_id, $this->promo_code, $customer);
    }

    #[Computed]
    public function services()
    {
        return ServiceType::active()->get();
    }

    #[Computed]
    public function unitTypes()
    {
        return UnitType::active()->get();
    }

    #[Computed]
    public function zones()
    {
        return TravelZone::active()->get();
    }

    protected function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.service_type_id' => ['required', 'exists:service_types,id'],
            'items.*.unit_type_id' => ['required', 'exists:unit_types,id'],
            'items.*.horsepower' => ['required', 'numeric', 'min:0.25', 'max:20'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.brand' => ['nullable', 'string', 'max:60'],
            'travel_zone_id' => ['required', 'exists:travel_zones,id'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (! preg_match('/^09\d{9}$/', Customer::normalizePhone((string) $value))) {
                    $fail('Enter a PH mobile number, like 0917 123 4567.');
                }
            }],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['required', 'string', 'max:255'],
            'problem' => ['nullable', 'string', 'max:2000'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_slot' => ['required', 'in:'.implode(',', array_keys(Inquiry::SLOTS))],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'photos' => ['array', 'max:4'],
            'photos.*' => ['image', 'max:5120'],
        ];
    }

    protected function messages(): array
    {
        return [
            'travel_zone_id.required' => 'Pick the area closest to you.',
            'photos.*.image' => 'Photos must be images (JPG, PNG or WebP).',
            'photos.*.max' => 'Each photo must be 5 MB or less.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'items.*.service_type_id' => 'service',
            'items.*.unit_type_id' => 'unit type',
            'items.*.horsepower' => 'horsepower',
            'items.*.quantity' => 'quantity',
            'travel_zone_id' => 'area',
            'preferred_date' => 'date',
        ];
    }

    public function updatedPhotos(): void
    {
        $this->validateOnly('photos');
        $this->validateOnly('photos.*');
    }

    public function submit(): void
    {
        $key = 'inquiry:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['name' => 'Too many requests. Please try again in a few minutes or message us on Messenger.']);
        }

        $data = $this->validate();
        RateLimiter::hit($key, 600);

        $inquiry = DB::transaction(function () use ($data) {
            $customer = Customer::firstOrNew(['phone' => Customer::normalizePhone($data['phone'])]);
            $customer->fill([
                'name' => $data['name'],
                'email' => $data['email'] ?: $customer->email,
                'address' => $data['address'],
                'travel_zone_id' => $data['travel_zone_id'],
            ])->save();

            $estimate = app(PricingEngine::class)->estimate($data['items'], $data['travel_zone_id'], $data['promo_code'], $customer);

            $inquiry = Inquiry::create([
                'customer_id' => $customer->id,
                'travel_zone_id' => $data['travel_zone_id'],
                'channel' => 'web',
                'problem' => $data['problem'] ?: null,
                'address' => $data['address'],
                'preferred_date' => $data['preferred_date'],
                'preferred_slot' => $data['preferred_slot'],
                'promo_code' => $data['promo_code'] ?: null,
                'photos' => collect($this->photos)->map(fn ($photo) => $photo->store('inquiries', 'public'))->all(),
                'estimate_total' => $estimate->isEmpty() ? null : $estimate->total(),
            ]);

            foreach ($data['items'] as $item) {
                $inquiry->items()->create([
                    'service_type_id' => $item['service_type_id'],
                    'unit_type_id' => $item['unit_type_id'],
                    'horsepower' => $item['horsepower'],
                    'quantity' => $item['quantity'],
                    'brand' => $item['brand'] ?: null,
                ]);
            }

            $this->submittedHasDiagnostic = $estimate->hasDiagnostic;

            return $inquiry;
        });

        $this->submittedReference = $inquiry->reference;
        $this->submittedTotal = (float) $inquiry->estimate_total;
    }

    public function startOver(): void
    {
        $this->reset();
        $this->mount();
    }

    public function render()
    {
        return view('livewire.inquiry-form');
    }
}
