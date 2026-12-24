<?php

namespace Modules\CoreHr\Livewire\Tabs;

use App\Exceptions\Domain\DomainException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\CoreHr\Enums\ArriveWorkFrom;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Enums\Gender;
use Modules\CoreHr\Enums\MaritalStatus;
use Modules\CoreHr\Exceptions\InvalidNic;
use Modules\CoreHr\Livewire\Concerns\RejectsResignedMutations;
use Modules\CoreHr\Livewire\Concerns\SubmitsEmploymentRequests;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\GnDivision;
use Modules\CoreHr\Models\Person;
use Modules\CoreHr\Models\PersonContact;
use Modules\CoreHr\Models\PersonDependent;
use Modules\CoreHr\Models\PersonEmergencyContact;
use Modules\CoreHr\Models\PersonExperience;
use Modules\CoreHr\Models\PersonQualification;
use Modules\CoreHr\Models\Region;
use Modules\CoreHr\Models\Relationship;
use Modules\CoreHr\Services\PersonPhotoService;
use Modules\CoreHr\Support\EditChangePreview;
use Modules\CoreHr\Support\Nic;
use Modules\CoreHr\Support\SriLankaGeo;

class Personal extends Component
{
    use RejectsResignedMutations;
    use SubmitsEmploymentRequests;
    use WithFileUploads;

    private const ADDRESS_TYPES = ['PERMANENT'];

    private const CHILD_KINDS = ['emergency', 'dependent', 'qualification', 'experience'];

    public Employment $employment;

    public string $nic = '';

    public string $dateOfBirth = '';

    public string $gender = '';

    public string $fullName = '';

    public string $nameWithInitials = '';

    public string $callingName = '';

    public string $maritalStatus = '';

    public string $nationality = '';

    public string $drivingLicenceNo = '';

    /** Primary mobile contact number (person_contacts MOBILE). */
    public string $mobile = '';

    public ?int $mobileContactId = null;

    public string $landlineNo = '';

    public string $officeNo = '';

    public string $region = '';

    public string $arriveWorkFrom = '';

    public string $province = '';

    public string $electorateDistrict = '';

    public string $gnDivision = '';

    public string $distanceKm = '';

    /** @var array<string, array{line1: string, line2: string, city: string, district: string, postal_code: string}> */
    public array $addresses = [];

    public string $newContactType = 'MOBILE';

    public string $newContactValue = '';

    public bool $newContactPrimary = false;

    public bool $showContactForm = false;

    public ?int $editingContactId = null;

    public bool $showChildForm = false;

    public string $childKind = '';

    public ?int $editingChildId = null;

    public string $childName = '';

    public string $childRelationship = '';

    public string $childPhone = '';

    public string $childAddress = '';

    public string $childDateOfBirth = '';

    public string $childType = '';

    public string $childInstitute = '';

    public string $childTitle = '';

    public string $childYear = '';

    public string $childEmployer = '';

    public string $childJobTitle = '';

    public string $childFromDate = '';

    public string $childToDate = '';

    /** @var mixed */
    public $photo = null;

    /** When true (edit employee modal), Add only queues rows; footer Save submits them. */
    public bool $deferRelatedSaves = false;

    /** When true, render the Profile sheet layout used by the list edit modal. */
    public bool $profileSheet = false;

    /** When true, render emergency/dependents/qualifications/experience after other edit panels. */
    public bool $relatedSectionsAtEnd = false;

    /** Reason supplied by the edit-modal approval dialog. */
    public string $approvalReason = '';

    /** @var list<array{id: ?int, type: string, value: string, is_primary: bool}> */
    public array $pendingContacts = [];

    /** @var list<int> */
    public array $removedContactIds = [];

    /** @var list<array{kind: string, id: ?int, payload: array<string, mixed>}> */
    public array $pendingChildren = [];

    /** @var list<array{kind: string, id: int}> */
    public array $removedChildren = [];

    private int $nextDraftId = -1;

    public function mount(
        Employment $employment,
        bool $deferRelatedSaves = false,
        bool $profileSheet = false,
        bool $relatedSectionsAtEnd = false,
    ): void {
        $this->employment = $employment;
        $this->deferRelatedSaves = $deferRelatedSaves;
        $this->profileSheet = $profileSheet;
        $this->relatedSectionsAtEnd = $relatedSectionsAtEnd;
        $this->flashOnParent = true;
        $this->fillFromPerson();
    }

    #[On('collect-edit-preview')]
    public function collectEditPreview(): array
    {
        $this->skipRender();
        $rows = $this->buildEditPreviewRows();
        $this->dispatch('edit-preview-chunk', changes: $rows);

        return $rows;
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    public function previewEditChanges(): array
    {
        $this->skipRender();

        return $this->buildEditPreviewRows();
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    private function buildEditPreviewRows(): array
    {
        $person = $this->employment->person()->with([
            'addresses',
            'contacts',
            'emergencyContacts',
            'dependents',
            'qualifications',
            'experience',
        ])->firstOrFail();
        $changed = $this->changedPersonFields($person);
        $rows = [];

        if (is_array($changed)) {
            foreach ($changed as $field => $newValue) {
                if ($field === 'addresses') {
                    $current = $person->addresses->first(fn ($address) => $address->type->value === 'PERMANENT');
                    $old = $current === null
                        ? '—'
                        : trim(implode(', ', array_filter([$current->line1, $current->city])));
                    $first = is_array($newValue) ? ($newValue[0] ?? []) : [];
                    $new = trim(implode(', ', array_filter([
                        is_array($first) ? ($first['line1'] ?? '') : '',
                        is_array($first) ? ($first['city'] ?? '') : '',
                    ])));
                    $rows[] = EditChangePreview::row('addresses', EditChangePreview::labelFor('addresses'), $old, $new !== '' ? $new : '—');

                    continue;
                }

                if (in_array($field, ['first_name', 'middle_name', 'last_name'], true)) {
                    continue;
                }

                $old = $field === 'nic'
                    ? (string) ($person->nic_as_entered ?: $person->nic)
                    : $person->getAttribute($field);
                $rows[] = EditChangePreview::row(
                    $field,
                    EditChangePreview::labelFor($field),
                    $old,
                    $newValue,
                );
            }
        }

        if ($this->mobileContactChanged($person)) {
            $currentMobile = $person->contacts
                ->where('type', ContactType::MOBILE)
                ->sortByDesc('is_primary')
                ->first();
            $rows[] = EditChangePreview::row(
                'mobile',
                EditChangePreview::labelFor('mobile'),
                $currentMobile?->value,
                trim($this->mobile),
            );
        }

        $pendingIds = [];
        foreach ($this->pendingChildren as $child) {
            $kind = (string) ($child['kind'] ?? '');
            $payload = is_array($child['payload'] ?? null) ? $child['payload'] : [];
            $id = isset($child['id']) ? (int) $child['id'] : 0;
            $pendingIds[$kind.'#'.$id] = true;
            $rows[] = EditChangePreview::row(
                'related_'.$kind.'_'.$id,
                EditChangePreview::relatedLabel($kind),
                $id > 0 ? $this->childSummaryFromStored($person, $kind, $id) : '—',
                $this->childSummaryFromPayload($kind, $payload),
            );
        }

        foreach ($this->removedChildren as $removed) {
            $kind = (string) ($removed['kind'] ?? 'item');
            $id = (int) ($removed['id'] ?? 0);
            $rows[] = EditChangePreview::row(
                'remove_'.$kind.'_'.$id,
                EditChangePreview::relatedLabel($kind),
                $this->childSummaryFromStored($person, $kind, $id),
                'Remove',
            );
        }

        $open = $this->openChildPreviewPayload();
        if ($open !== null) {
            $kind = $open['kind'];
            $id = $open['id'];
            if (! isset($pendingIds[$kind.'#'.$id])) {
                $old = $id > 0 ? $this->childSummaryFromStored($person, $kind, $id) : '—';
                $new = $this->childSummaryFromPayload($kind, $open['payload']);
                if ($old !== $new) {
                    $rows[] = EditChangePreview::row(
                        'related_open_'.$kind,
                        EditChangePreview::relatedLabel($kind),
                        $old,
                        $new,
                    );
                }
            }
        }

        return $rows;
    }

    private function childSummaryFromPayload(string $kind, array $payload): string
    {
        return match ($kind) {
            'emergency' => trim(($payload['name'] ?? '').' · '.($payload['relationship'] ?? '').' · '.($payload['phone'] ?? '')),
            'dependent' => trim(($payload['name'] ?? '').' · '.($payload['relationship'] ?? '')),
            'qualification' => trim(($payload['type'] ?? '').' · '.($payload['title'] ?? '')),
            'experience' => trim(($payload['employer'] ?? '').' · '.($payload['job_title'] ?? '')),
            default => $kind,
        };
    }

    private function childSummaryFromStored(Person $person, string $kind, int $id): string
    {
        $row = match ($kind) {
            'emergency' => $person->emergencyContacts->firstWhere('id', $id),
            'dependent' => $person->dependents->firstWhere('id', $id),
            'qualification' => $person->qualifications->firstWhere('id', $id),
            'experience' => $person->experience->firstWhere('id', $id),
            default => null,
        };

        if ($row === null) {
            return '—';
        }

        return $this->childSummaryFromPayload($kind, [
            'name' => $row->name ?? '',
            'relationship' => $row->relationship ?? '',
            'phone' => $row->phone ?? '',
            'type' => $row->type ?? '',
            'title' => $row->title ?? '',
            'employer' => $row->employer ?? '',
            'job_title' => $row->job_title ?? '',
        ]);
    }

    /** @return array{kind: string, id: int, payload: array<string, mixed>}|null */
    private function openChildPreviewPayload(): ?array
    {
        if (! $this->deferRelatedSaves || ! $this->showChildForm || $this->childKind === '') {
            return null;
        }

        $payload = match ($this->childKind) {
            'emergency' => [
                'name' => trim($this->childName),
                'relationship' => trim($this->childRelationship),
                'phone' => trim($this->childPhone),
                'address' => trim($this->childAddress) !== '' ? trim($this->childAddress) : null,
            ],
            'dependent' => [
                'name' => trim($this->childName),
                'relationship' => trim($this->childRelationship),
                'date_of_birth' => trim($this->childDateOfBirth) !== '' ? trim($this->childDateOfBirth) : null,
            ],
            'qualification' => [
                'type' => trim($this->childType),
                'institute' => trim($this->childInstitute),
                'title' => trim($this->childTitle),
                'year' => trim($this->childYear) !== '' ? trim($this->childYear) : null,
            ],
            'experience' => [
                'employer' => trim($this->childEmployer),
                'job_title' => trim($this->childJobTitle),
                'from_date' => trim($this->childFromDate) !== '' ? trim($this->childFromDate) : null,
                'to_date' => trim($this->childToDate) !== '' ? trim($this->childToDate) : null,
            ],
            default => [],
        };

        if ($payload === [] || collect($payload)->filter(fn ($value) => $value !== null && $value !== '')->isEmpty()) {
            return null;
        }

        return [
            'kind' => $this->childKind,
            'id' => $this->editingChildId ?? 0,
            'payload' => $payload,
        ];
    }

    #[On('save-edit-form')]
    public function saveFromEditForm(string $reason = '', string $effectiveDate = ''): void
    {
        if (! auth()->user()?->can('employee.update')) {
            return;
        }

        $this->approvalReason = trim($reason) !== '' ? trim($reason) : 'Personal details update';

        if ($this->deferRelatedSaves && $this->openChildPreviewPayload() !== null) {
            $this->saveChild();
            if ($this->getErrorBag()->isNotEmpty()) {
                $this->dispatch('edit-form-error', message: 'Complete the related details form, or cancel it.');

                return;
            }
        }

        $this->save();

        if ($this->errorMessage === 'Nothing was changed.') {
            $this->errorMessage = '';
        }

        if ($this->errorMessage !== '') {
            $this->dispatch('edit-form-error', message: $this->errorMessage);

            return;
        }

        $relatedSent = $this->flushDeferredRelated();
        if ($relatedSent > 0 && $this->message === '') {
            $this->message = $relatedSent === 1
                ? 'Sent for approval.'
                : "Sent for approval ({$relatedSent} changes).";
            $this->dispatch('employment-updated', message: $this->message);
        }

        // Parent modal shows the alert; keep this step quiet.
        $this->message = '';
        $this->errorMessage = '';
        $this->approvalReason = '';
    }

    public function save(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        $this->validate([
            'nic' => ['required', 'string', 'max:12'],
            'dateOfBirth' => ['required', 'date_format:Y-m-d'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'fullName' => ['required', 'string', 'max:150'],
            'nameWithInitials' => ['required', 'string', 'max:150'],
            'callingName' => ['nullable', 'string', 'max:100'],
            'maritalStatus' => ['nullable', Rule::enum(MaritalStatus::class)],
            'nationality' => ['nullable', 'string', 'max:50'],
            'drivingLicenceNo' => ['nullable', 'string', 'max:50'],
            'mobile' => ['nullable', 'string', 'max:20', 'regex:/^$|^0[0-9]{9}$/'],
            'landlineNo' => ['nullable', 'string', 'max:20'],
            'officeNo' => ['nullable', 'string', 'max:20'],
            'region' => ['nullable', 'string', 'max:50', Rule::in(array_merge([''], Region::activeNames()))],
            'arriveWorkFrom' => ['nullable', Rule::enum(ArriveWorkFrom::class)],
            'province' => ['nullable', 'string', 'max:50', Rule::in(SriLankaGeo::provinces())],
            'electorateDistrict' => ['nullable', 'string', 'max:50', Rule::in(SriLankaGeo::districts())],
            'gnDivision' => ['nullable', 'string', 'max:100'],
            'distanceKm' => ['nullable', 'numeric', 'min:0'],
            'addresses.*.line1' => ['nullable', 'string', 'max:150'],
            'addresses.*.line2' => ['nullable', 'string', 'max:150'],
            'addresses.*.city' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            Nic::normalise($this->nic);
        } catch (InvalidNic $e) {
            $this->addError('nic', $e->getMessage());

            return;
        }

        $current = $this->employment->person()->with(['addresses', 'contacts'])->firstOrFail();
        $person = $this->changedPersonFields($current);
        $mobileChanged = $this->mobileContactChanged($current);

        if ($person === null) {
            return;
        }

        if ($person === [] && ! $mobileChanged) {
            $this->errorMessage = 'Nothing was changed.';

            return;
        }

        $reason = trim($this->approvalReason) !== '' ? trim($this->approvalReason) : 'Personal details update';

        if ($person !== []) {
            $this->submitRequest('UPDATE_PERSON', ['person' => $person, 'reason' => $reason]);
        }

        if ($mobileChanged) {
            $this->submitMobileContact();
        }
    }

    public function openAddContact(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->resetContactForm();
        $this->showContactForm = true;
    }

    public function openEditContact(int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $data = $this->contactEditValues($id);
        $this->resetContactForm();
        $this->editingContactId = $id;
        $this->newContactType = $data['type'];
        $this->newContactValue = $data['value'];
        $this->newContactPrimary = $data['is_primary'];
        $this->showContactForm = true;
    }

    public function closeContactForm(): void
    {
        $this->showContactForm = false;
        $this->resetContactForm();
    }

    public function saveContact(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        $this->validate([
            'newContactType' => ['required', Rule::enum(ContactType::class)],
            'newContactValue' => ['required', 'string', 'max:150'],
            'newContactPrimary' => ['boolean'],
        ]);

        $contact = [
            'type' => $this->newContactType,
            'value' => trim($this->newContactValue),
            'is_primary' => $this->newContactPrimary,
        ];
        if ($this->editingContactId !== null) {
            $contact['id'] = $this->editingContactId;
        }

        if ($this->deferRelatedSaves) {
            $this->queueContact($contact);
            $this->closeContactForm();

            return;
        }

        if ($this->submitRequest('UPSERT_CONTACT', ['contact' => $contact])) {
            $this->closeContactForm();
        }
    }

    public function removeContact(int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        if ($this->deferRelatedSaves) {
            $this->queueRemoveContact($id);

            return;
        }

        $this->findContact($id);
        $this->submitRequest('REMOVE_CONTACT', ['contact_id' => $id]);
    }

    private function resetContactForm(): void
    {
        $this->editingContactId = null;
        $this->newContactType = 'MOBILE';
        $this->newContactValue = '';
        $this->newContactPrimary = false;
        $this->resetValidation(['newContactType', 'newContactValue', 'newContactPrimary']);
    }

    private function findContact(int $id): PersonContact
    {
        return PersonContact::query()
            ->where('person_id', $this->employment->person_id)
            ->findOrFail($id);
    }

    public function uploadPhoto(PersonPhotoService $photos): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->flashOnParent = false;
        $this->message = '';
        $this->errorMessage = '';

        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        try {
            $photos->store($this->employment->person()->firstOrFail(), $this->photo);
        } catch (DomainException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->reset('photo');
        $this->employment = $this->employment->fresh(['person']) ?? $this->employment;
        $this->message = 'Photo saved.';
        $this->dispatch('employment-updated', message: '');
    }

    public function removePhoto(PersonPhotoService $photos): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->flashOnParent = false;
        $this->message = '';
        $this->errorMessage = '';

        $photos->delete($this->employment->person()->firstOrFail());
        $this->employment = $this->employment->fresh(['person']) ?? $this->employment;
        $this->message = 'Photo removed.';
        $this->dispatch('employment-updated', message: '');
    }

    public function openAddEmergency(): void
    {
        $this->openAdd('emergency');
    }

    public function openAddDependent(): void
    {
        $this->openAdd('dependent');
    }

    public function openAddQualification(): void
    {
        $this->openAdd('qualification');
    }

    public function openAddExperience(): void
    {
        $this->openAdd('experience');
    }

    public function openEditEmergency(int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $data = $this->childEditValues('emergency', $id);
        $this->resetChildForm();
        $this->childKind = 'emergency';
        $this->editingChildId = $id;
        $this->childName = $data['name'];
        $this->childRelationship = $data['relationship'];
        $this->childPhone = $data['phone'];
        $this->childAddress = $data['address'];
        $this->showChildForm = true;
    }

    public function openEditDependent(int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $data = $this->childEditValues('dependent', $id);
        $this->resetChildForm();
        $this->childKind = 'dependent';
        $this->editingChildId = $id;
        $this->childName = $data['name'];
        $this->childRelationship = $data['relationship'];
        $this->childDateOfBirth = $data['date_of_birth'];
        $this->showChildForm = true;
    }

    public function openEditQualification(int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $data = $this->childEditValues('qualification', $id);
        $this->resetChildForm();
        $this->childKind = 'qualification';
        $this->editingChildId = $id;
        $this->childType = $data['type'];
        $this->childInstitute = $data['institute'];
        $this->childTitle = $data['title'];
        $this->childYear = $data['year'];
        $this->showChildForm = true;
    }

    public function openEditExperience(int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $data = $this->childEditValues('experience', $id);
        $this->resetChildForm();
        $this->childKind = 'experience';
        $this->editingChildId = $id;
        $this->childEmployer = $data['employer'];
        $this->childJobTitle = $data['job_title'];
        $this->childFromDate = $data['from_date'];
        $this->childToDate = $data['to_date'];
        $this->showChildForm = true;
    }

    public function closeChildForm(): void
    {
        $this->showChildForm = false;
        $this->resetChildForm();
    }

    public function saveChild(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        if (! in_array($this->childKind, self::CHILD_KINDS, true)) {
            return;
        }

        $payload = match ($this->childKind) {
            'emergency' => $this->validatedEmergency(),
            'dependent' => $this->validatedDependent(),
            'qualification' => $this->validatedQualification(),
            'experience' => $this->validatedExperience(),
        };

        if ($this->editingChildId !== null) {
            $payload['id'] = $this->editingChildId;
        }

        if ($this->deferRelatedSaves) {
            $this->queueChild($this->childKind, $payload);
            $this->closeChildForm();

            return;
        }

        if ($this->submitRequest('UPSERT_CHILD', ['kind' => $this->childKind, 'child' => $payload])) {
            $this->closeChildForm();
        }
    }

    public function removeChild(string $kind, int $id): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        if (! in_array($kind, self::CHILD_KINDS, true)) {
            return;
        }

        if ($this->deferRelatedSaves) {
            $this->queueRemoveChild($kind, $id);

            return;
        }

        $this->findChild($kind, $id);
        $this->submitRequest('REMOVE_CHILD', ['kind' => $kind, 'child_id' => $id]);
    }

    private function openAdd(string $kind): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->resetChildForm();
        $this->childKind = $kind;
        $this->editingChildId = null;
        $this->showChildForm = true;
    }

    private function resetChildForm(): void
    {
        $this->resetValidation();
        $this->childKind = '';
        $this->editingChildId = null;
        $this->childName = '';
        $this->childRelationship = '';
        $this->childPhone = '';
        $this->childAddress = '';
        $this->childDateOfBirth = '';
        $this->childType = '';
        $this->childInstitute = '';
        $this->childTitle = '';
        $this->childYear = '';
        $this->childEmployer = '';
        $this->childJobTitle = '';
        $this->childFromDate = '';
        $this->childToDate = '';
    }

    /** @return array{name: string, relationship: string, phone: string, address: ?string} */
    private function validatedEmergency(): array
    {
        $validated = $this->validate([
            'childName' => ['required', 'string', 'max:150'],
            'childRelationship' => ['required', 'string', 'max:50', Rule::in(Relationship::activeNames())],
            'childPhone' => ['required', 'string', 'max:20'],
            'childAddress' => ['nullable', 'string', 'max:255'],
        ]);

        return [
            'name' => $validated['childName'],
            'relationship' => $validated['childRelationship'],
            'phone' => $validated['childPhone'],
            'address' => ($validated['childAddress'] ?? '') !== '' ? $validated['childAddress'] : null,
        ];
    }

    /** @return array{name: string, relationship: string, date_of_birth: ?string} */
    private function validatedDependent(): array
    {
        $validated = $this->validate([
            'childName' => ['required', 'string', 'max:150'],
            'childRelationship' => ['required', 'string', 'max:50', Rule::in(Relationship::activeNames())],
            'childDateOfBirth' => $this->childDateOfBirth === ''
                ? ['nullable']
                : ['date'],
        ]);

        return [
            'name' => $validated['childName'],
            'relationship' => $validated['childRelationship'],
            'date_of_birth' => $this->childDateOfBirth === '' ? null : $validated['childDateOfBirth'],
        ];
    }

    /** @return array{type: string, institute: string, title: string, year: ?int} */
    private function validatedQualification(): array
    {
        $rules = [
            'childType' => ['required', 'string', 'max:50'],
            'childInstitute' => ['required', 'string', 'max:150'],
            'childTitle' => ['required', 'string', 'max:150'],
            'childYear' => $this->childYear === ''
                ? ['nullable']
                : ['integer', 'min:1900', 'max:2100'],
        ];

        $validated = $this->validate($rules);

        return [
            'type' => $validated['childType'],
            'institute' => $validated['childInstitute'],
            'title' => $validated['childTitle'],
            'year' => $this->childYear === '' ? null : (int) $validated['childYear'],
        ];
    }

    /** @return array{employer: string, job_title: string, from_date: string, to_date: ?string} */
    private function validatedExperience(): array
    {
        $validated = $this->validate([
            'childEmployer' => ['required', 'string', 'max:150'],
            'childJobTitle' => ['required', 'string', 'max:150'],
            'childFromDate' => ['required', 'date'],
            'childToDate' => $this->childToDate === ''
                ? ['nullable']
                : ['date', 'after_or_equal:childFromDate'],
        ]);

        return [
            'employer' => $validated['childEmployer'],
            'job_title' => $validated['childJobTitle'],
            'from_date' => $validated['childFromDate'],
            'to_date' => $this->childToDate === '' ? null : $validated['childToDate'],
        ];
    }

    private function findChild(string $kind, int $id): Model
    {
        $class = match ($kind) {
            'emergency' => PersonEmergencyContact::class,
            'dependent' => PersonDependent::class,
            'qualification' => PersonQualification::class,
            'experience' => PersonExperience::class,
        };

        return $class::query()
            ->where('person_id', $this->employment->person_id)
            ->findOrFail($id);
    }

    /** @param  array{type: string, value: string, is_primary: bool, id?: int}  $contact */
    private function queueContact(array $contact): void
    {
        $id = isset($contact['id']) ? (int) $contact['id'] : null;
        if ($id === null) {
            $id = $this->nextDraftId--;
            $contact['id'] = $id;
        } else {
            $this->pendingContacts = array_values(array_filter(
                $this->pendingContacts,
                fn (array $row) => (int) $row['id'] !== $id,
            ));
            $this->removedContactIds = array_values(array_filter(
                $this->removedContactIds,
                fn (int $removedId) => $removedId !== $id,
            ));
        }

        $this->pendingContacts[] = [
            'id' => $id,
            'type' => $contact['type'],
            'value' => $contact['value'],
            'is_primary' => (bool) $contact['is_primary'],
        ];
    }

    private function queueRemoveContact(int $id): void
    {
        $this->pendingContacts = array_values(array_filter(
            $this->pendingContacts,
            fn (array $row) => (int) $row['id'] !== $id,
        ));

        if ($id < 1) {
            return;
        }

        $this->findContact($id);
        if (! in_array($id, $this->removedContactIds, true)) {
            $this->removedContactIds[] = $id;
        }
    }

    /** @param  array<string, mixed>  $payload */
    private function queueChild(string $kind, array $payload): void
    {
        $id = isset($payload['id']) ? (int) $payload['id'] : null;
        if ($id === null) {
            $id = $this->nextDraftId--;
            $payload['id'] = $id;
        } else {
            $this->pendingChildren = array_values(array_filter(
                $this->pendingChildren,
                fn (array $row) => ! ($row['kind'] === $kind && (int) $row['id'] === $id),
            ));
            $this->removedChildren = array_values(array_filter(
                $this->removedChildren,
                fn (array $row) => ! ($row['kind'] === $kind && (int) $row['id'] === $id),
            ));
        }

        $this->pendingChildren[] = [
            'kind' => $kind,
            'id' => $id,
            'payload' => $payload,
        ];
    }

    private function queueRemoveChild(string $kind, int $id): void
    {
        $this->pendingChildren = array_values(array_filter(
            $this->pendingChildren,
            fn (array $row) => ! ($row['kind'] === $kind && (int) $row['id'] === $id),
        ));

        if ($id < 1) {
            return;
        }

        $this->findChild($kind, $id);
        foreach ($this->removedChildren as $row) {
            if ($row['kind'] === $kind && (int) $row['id'] === $id) {
                return;
            }
        }
        $this->removedChildren[] = ['kind' => $kind, 'id' => $id];
    }

    private function flushDeferredRelated(): int
    {
        if (! $this->deferRelatedSaves) {
            return 0;
        }

        $sent = 0;
        $previousFlash = $this->flashOnParent;
        $this->flashOnParent = false;

        foreach ($this->pendingContacts as $contact) {
            $payload = [
                'type' => $contact['type'],
                'value' => $contact['value'],
                'is_primary' => $contact['is_primary'],
            ];
            if ((int) $contact['id'] > 0) {
                $payload['id'] = (int) $contact['id'];
            }

            if (! $this->submitRequest('UPSERT_CONTACT', ['contact' => $payload])) {
                $this->flashOnParent = $previousFlash;

                return $sent;
            }
            $sent++;
        }

        foreach ($this->removedContactIds as $contactId) {
            if (! $this->submitRequest('REMOVE_CONTACT', ['contact_id' => $contactId])) {
                $this->flashOnParent = $previousFlash;

                return $sent;
            }
            $sent++;
        }

        foreach ($this->pendingChildren as $child) {
            $payload = $child['payload'];
            if ((int) $child['id'] < 1) {
                unset($payload['id']);
            }

            if (! $this->submitRequest('UPSERT_CHILD', ['kind' => $child['kind'], 'child' => $payload])) {
                $this->flashOnParent = $previousFlash;

                return $sent;
            }
            $sent++;
        }

        foreach ($this->removedChildren as $child) {
            if (! $this->submitRequest('REMOVE_CHILD', [
                'kind' => $child['kind'],
                'child_id' => $child['id'],
            ])) {
                $this->flashOnParent = $previousFlash;

                return $sent;
            }
            $sent++;
        }

        $this->flashOnParent = $previousFlash;
        $this->pendingContacts = [];
        $this->removedContactIds = [];
        $this->pendingChildren = [];
        $this->removedChildren = [];

        return $sent;
    }

    /** @return array{type: string, value: string, is_primary: bool} */
    private function contactEditValues(int $id): array
    {
        foreach ($this->pendingContacts as $contact) {
            if ((int) $contact['id'] === $id) {
                return [
                    'type' => $contact['type'],
                    'value' => $contact['value'],
                    'is_primary' => (bool) $contact['is_primary'],
                ];
            }
        }

        $contact = $this->findContact($id);

        return [
            'type' => $contact->type->value,
            'value' => $contact->value,
            'is_primary' => (bool) $contact->is_primary,
        ];
    }

    /** @return array<string, string> */
    private function childEditValues(string $kind, int $id): array
    {
        foreach ($this->pendingChildren as $row) {
            if ($row['kind'] === $kind && (int) $row['id'] === $id) {
                return $this->childPayloadToForm($kind, $row['payload']);
            }
        }

        $model = $this->findChild($kind, $id);

        return match ($kind) {
            'emergency' => [
                'name' => $model->name,
                'relationship' => $model->relationship,
                'phone' => $model->phone,
                'address' => (string) $model->address,
            ],
            'dependent' => [
                'name' => $model->name,
                'relationship' => $model->relationship,
                'date_of_birth' => $model->date_of_birth?->format('Y-m-d') ?? '',
            ],
            'qualification' => [
                'type' => $model->type,
                'institute' => $model->institute,
                'title' => $model->title,
                'year' => $model->year !== null ? (string) $model->year : '',
            ],
            'experience' => [
                'employer' => $model->employer,
                'job_title' => $model->job_title,
                'from_date' => $model->from_date->format('Y-m-d'),
                'to_date' => $model->to_date?->format('Y-m-d') ?? '',
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function childPayloadToForm(string $kind, array $payload): array
    {
        return match ($kind) {
            'emergency' => [
                'name' => (string) ($payload['name'] ?? ''),
                'relationship' => (string) ($payload['relationship'] ?? ''),
                'phone' => (string) ($payload['phone'] ?? ''),
                'address' => (string) ($payload['address'] ?? ''),
            ],
            'dependent' => [
                'name' => (string) ($payload['name'] ?? ''),
                'relationship' => (string) ($payload['relationship'] ?? ''),
                'date_of_birth' => (string) ($payload['date_of_birth'] ?? ''),
            ],
            'qualification' => [
                'type' => (string) ($payload['type'] ?? ''),
                'institute' => (string) ($payload['institute'] ?? ''),
                'title' => (string) ($payload['title'] ?? ''),
                'year' => isset($payload['year']) && $payload['year'] !== null ? (string) $payload['year'] : '',
            ],
            'experience' => [
                'employer' => (string) ($payload['employer'] ?? ''),
                'job_title' => (string) ($payload['job_title'] ?? ''),
                'from_date' => (string) ($payload['from_date'] ?? ''),
                'to_date' => (string) ($payload['to_date'] ?? ''),
            ],
            default => [],
        };
    }

    /** @return list<object> */
    private function displayContacts($person): array
    {
        $rows = [];
        foreach ($person->contacts as $contact) {
            if (in_array((int) $contact->id, $this->removedContactIds, true)) {
                continue;
            }
            if ($this->pendingContactFor((int) $contact->id) !== null) {
                continue;
            }
            $rows[] = (object) [
                'id' => $contact->id,
                'type' => $contact->type,
                'value' => $contact->value,
                'is_primary' => $contact->is_primary,
                'pending' => false,
            ];
        }

        foreach ($this->pendingContacts as $contact) {
            $rows[] = (object) [
                'id' => $contact['id'],
                'type' => ContactType::from($contact['type']),
                'value' => $contact['value'],
                'is_primary' => $contact['is_primary'],
                'pending' => true,
            ];
        }

        return $rows;
    }

    /** @return array{id: ?int, type: string, value: string, is_primary: bool}|null */
    private function pendingContactFor(int $id): ?array
    {
        foreach ($this->pendingContacts as $contact) {
            if ((int) $contact['id'] === $id) {
                return $contact;
            }
        }

        return null;
    }

    /** @return list<object> */
    private function displayChildren($person, string $kind): array
    {
        $collection = match ($kind) {
            'emergency' => $person->emergencyContacts,
            'dependent' => $person->dependents,
            'qualification' => $person->qualifications,
            'experience' => $person->experience,
            default => collect(),
        };

        $rows = [];
        foreach ($collection as $row) {
            if ($this->childIsRemoved($kind, (int) $row->id)) {
                continue;
            }
            if ($this->pendingChildFor($kind, (int) $row->id) !== null) {
                continue;
            }
            $rows[] = $this->childDisplayFromModel($kind, $row, false);
        }

        foreach ($this->pendingChildren as $pending) {
            if ($pending['kind'] !== $kind) {
                continue;
            }
            $rows[] = $this->childDisplayFromPayload($kind, (int) $pending['id'], $pending['payload'], true);
        }

        return $rows;
    }

    private function childIsRemoved(string $kind, int $id): bool
    {
        foreach ($this->removedChildren as $row) {
            if ($row['kind'] === $kind && (int) $row['id'] === $id) {
                return true;
            }
        }

        return false;
    }

    /** @return array{kind: string, id: ?int, payload: array<string, mixed>}|null */
    private function pendingChildFor(string $kind, int $id): ?array
    {
        foreach ($this->pendingChildren as $row) {
            if ($row['kind'] === $kind && (int) $row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    private function childDisplayFromModel(string $kind, Model $row, bool $pending): object
    {
        return match ($kind) {
            'emergency' => (object) [
                'id' => $row->id,
                'name' => $row->name,
                'relationship' => $row->relationship,
                'phone' => $row->phone,
                'address' => $row->address,
                'pending' => $pending,
            ],
            'dependent' => (object) [
                'id' => $row->id,
                'name' => $row->name,
                'relationship' => $row->relationship,
                'date_of_birth' => $row->date_of_birth,
                'pending' => $pending,
            ],
            'qualification' => (object) [
                'id' => $row->id,
                'title' => $row->title,
                'type' => $row->type,
                'institute' => $row->institute,
                'year' => $row->year,
                'pending' => $pending,
            ],
            'experience' => (object) [
                'id' => $row->id,
                'job_title' => $row->job_title,
                'employer' => $row->employer,
                'from_date' => $row->from_date,
                'to_date' => $row->to_date,
                'pending' => $pending,
            ],
            default => (object) ['id' => $row->id, 'pending' => $pending],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function childDisplayFromPayload(string $kind, int $id, array $payload, bool $pending): object
    {
        return match ($kind) {
            'emergency' => (object) [
                'id' => $id,
                'name' => (string) ($payload['name'] ?? ''),
                'relationship' => (string) ($payload['relationship'] ?? ''),
                'phone' => (string) ($payload['phone'] ?? ''),
                'address' => $payload['address'] ?? null,
                'pending' => $pending,
            ],
            'dependent' => (object) [
                'id' => $id,
                'name' => (string) ($payload['name'] ?? ''),
                'relationship' => (string) ($payload['relationship'] ?? ''),
                'date_of_birth' => isset($payload['date_of_birth']) && $payload['date_of_birth']
                    ? CarbonImmutable::parse((string) $payload['date_of_birth'])
                    : null,
                'pending' => $pending,
            ],
            'qualification' => (object) [
                'id' => $id,
                'title' => (string) ($payload['title'] ?? ''),
                'type' => (string) ($payload['type'] ?? ''),
                'institute' => (string) ($payload['institute'] ?? ''),
                'year' => $payload['year'] ?? null,
                'pending' => $pending,
            ],
            'experience' => (object) [
                'id' => $id,
                'job_title' => (string) ($payload['job_title'] ?? ''),
                'employer' => (string) ($payload['employer'] ?? ''),
                'from_date' => CarbonImmutable::parse((string) ($payload['from_date'] ?? now()->toDateString())),
                'to_date' => isset($payload['to_date']) && $payload['to_date']
                    ? CarbonImmutable::parse((string) $payload['to_date'])
                    : null,
                'pending' => $pending,
            ],
            default => (object) ['id' => $id, 'pending' => $pending],
        };
    }

    /**
     * Fields the form actually changed. Null when an address row is incomplete.
     *
     * @return array<string, mixed>|null
     */
    private function changedPersonFields(Person $person): ?array
    {
        $storedName = trim((string) ($person->full_name ?: implode(' ', array_filter([
            $person->first_name,
            $person->middle_name,
            $person->last_name,
        ]))));

        $proposed = [
            'nic' => trim($this->nic),
            'date_of_birth' => $this->dateOfBirth,
            'gender' => $this->gender,
            'name_with_initials' => $this->nameWithInitials,
            'calling_name' => $this->callingName !== '' ? $this->callingName : null,
            'marital_status' => $this->maritalStatus !== '' ? $this->maritalStatus : null,
            'nationality' => $this->nationality !== '' ? $this->nationality : null,
            'driving_licence_no' => $this->drivingLicenceNo !== '' ? $this->drivingLicenceNo : null,
            'landline_no' => $this->landlineNo !== '' ? $this->landlineNo : null,
            'office_no' => $this->officeNo !== '' ? $this->officeNo : null,
            'region' => $this->region !== '' ? $this->region : null,
            'arrive_work_from' => $this->arriveWorkFrom !== '' ? $this->arriveWorkFrom : null,
            'province' => $this->province !== '' ? $this->province : null,
            'electorate_district' => $this->electorateDistrict !== '' ? $this->electorateDistrict : null,
            'gn_division' => $this->gnDivision !== '' ? $this->gnDivision : null,
            'distance_km' => $this->distanceKm !== '' ? $this->distanceKm : null,
        ];

        if ($this->sameText($this->fullName, $storedName)) {
            unset($proposed['full_name'], $proposed['first_name'], $proposed['middle_name'], $proposed['last_name']);
        } else {
            [$firstName, $lastName] = $this->splitFullName($this->fullName);
            $proposed['full_name'] = trim($this->fullName);
            $proposed['first_name'] = $firstName;
            $proposed['middle_name'] = null;
            $proposed['last_name'] = $lastName;
        }

        $changed = [];
        foreach ($proposed as $field => $value) {
            $current = $field === 'nic'
                ? (string) ($person->nic_as_entered ?: $person->nic)
                : $person->getAttribute($field);

            if (! $this->samePersonValue($current, $value)) {
                $changed[$field] = $value;
            }
        }

        $addresses = [];
        foreach (self::ADDRESS_TYPES as $type) {
            $row = $this->addresses[$type] ?? [];
            $line1 = trim((string) ($row['line1'] ?? ''));
            $city = trim((string) ($row['city'] ?? ''));

            if ($line1 === '' && $city === '') {
                continue;
            }

            if ($line1 === '' || $city === '') {
                $this->addError("addresses.{$type}.".($line1 === '' ? 'line1' : 'city'), 'Enter both the first address line and the city.');

                return null;
            }

            $current = $person->addresses->first(fn ($address) => $address->type->value === $type);
            $line2 = trim((string) ($row['line2'] ?? ''));
            $district = trim((string) ($row['district'] ?? ''));
            $postal = trim((string) ($row['postal_code'] ?? ''));
            $next = [
                'type' => $type,
                'line1' => $line1,
                'line2' => $line2 !== '' ? $line2 : null,
                'city' => $city,
                'district' => $district !== '' ? $district : null,
                'postal_code' => $postal !== '' ? $postal : null,
            ];

            $same = $current !== null
                && $this->sameText($current->line1, $line1)
                && $this->sameText($current->line2, $line2)
                && $this->sameText($current->city, $city)
                && $this->sameText($current->district, $district)
                && $this->sameText($current->postal_code, $postal);

            if (! $same) {
                $addresses[] = $next;
            }
        }

        if ($addresses !== []) {
            $changed['addresses'] = $addresses;
        }

        return $changed;
    }

    private function samePersonValue(mixed $current, mixed $proposed): bool
    {
        if ($current instanceof \BackedEnum) {
            $current = $current->value;
        }

        if ($current instanceof \DateTimeInterface) {
            $current = $current->format('Y-m-d');
        }

        if (is_numeric($current) && is_numeric($proposed)) {
            return abs((float) $current - (float) $proposed) < 0.00001;
        }

        return $this->sameText($current, $proposed);
    }

    private function mobileContactChanged(Person $person): bool
    {
        $current = $person->contacts
            ->where('type', ContactType::MOBILE)
            ->sortByDesc('is_primary')
            ->first();

        $this->mobileContactId = $current?->id;

        return ! $this->sameText($current?->value, trim($this->mobile));
    }

    private function submitMobileContact(): void
    {
        $value = trim($this->mobile);

        if ($value === '') {
            if ($this->mobileContactId !== null && $this->mobileContactId > 0) {
                if ($this->deferRelatedSaves) {
                    if (! in_array($this->mobileContactId, $this->removedContactIds, true)) {
                        $this->removedContactIds[] = $this->mobileContactId;
                    }
                } else {
                    $this->submitRequest('REMOVE_CONTACT', ['contact_id' => $this->mobileContactId]);
                }
            }

            return;
        }

        $contact = [
            'type' => ContactType::MOBILE->value,
            'value' => $value,
            'is_primary' => true,
        ];

        if ($this->mobileContactId !== null && $this->mobileContactId > 0) {
            $contact['id'] = $this->mobileContactId;
        }

        if ($this->deferRelatedSaves) {
            $this->queueContact($contact);

            return;
        }

        $this->submitRequest('UPSERT_CONTACT', ['contact' => $contact]);
    }

    private function sameText(mixed $left, mixed $right): bool
    {
        $left = $left === null ? '' : trim((string) $left);
        $right = $right === null ? '' : trim((string) $right);

        return $left === $right;
    }

    private function fillFromPerson(): void
    {
        $person = $this->employment->person()->with(['addresses', 'contacts'])->firstOrFail();

        $this->nic = (string) ($person->nic_as_entered ?: $person->nic);
        $this->dateOfBirth = $person->date_of_birth?->format('Y-m-d') ?? '';
        $this->gender = $person->gender?->value ?? '';
        $this->fullName = trim((string) ($person->full_name ?: implode(' ', array_filter([
            $person->first_name,
            $person->middle_name,
            $person->last_name,
        ]))));
        $this->nameWithInitials = $person->name_with_initials;
        $this->callingName = (string) $person->calling_name;
        $this->maritalStatus = $person->marital_status?->value ?? '';
        $this->nationality = (string) $person->nationality;
        $this->drivingLicenceNo = (string) $person->driving_licence_no;
        $mobile = $person->contacts
            ->where('type', ContactType::MOBILE)
            ->sortByDesc('is_primary')
            ->first();
        $this->mobileContactId = $mobile?->id;
        $this->mobile = (string) ($mobile?->value ?? '');
        $this->landlineNo = (string) $person->landline_no;
        $this->officeNo = (string) $person->office_no;
        $this->region = (string) $person->region;
        $this->arriveWorkFrom = $person->arrive_work_from?->value ?? '';
        $this->province = (string) $person->province;
        $this->electorateDistrict = (string) $person->electorate_district;
        $this->gnDivision = (string) $person->gn_division;
        $this->distanceKm = $person->distance_km !== null ? (string) $person->distance_km : '';

        $this->addresses = [];
        foreach (self::ADDRESS_TYPES as $type) {
            $address = $person->addresses->first(fn ($a) => $a->type->value === $type);
            $this->addresses[$type] = [
                'line1' => (string) $address?->line1,
                'line2' => (string) $address?->line2,
                'city' => (string) $address?->city,
                'district' => (string) $address?->district,
                'postal_code' => (string) $address?->postal_code,
            ];
        }
    }

    public function placeholder(array $params = []): string
    {
        return <<<'HTML'
        <section class="profile-section" data-edit-panel-loading>
            <h3 class="profile-section-title">Personal details</h3>
            <p class="bg-white px-3 py-4 text-sm text-slate-500">Loading personal details…</p>
        </section>
        HTML;
    }

    public function render(): View
    {
        $this->authorize('employee.view');

        $person = $this->employment->person()->with([
            'contacts',
            'emergencyContacts',
            'dependents',
            'qualifications',
            'experience',
        ])->firstOrFail();

        $data = [
            'person' => $person,
            'displayContacts' => $this->displayContacts($person),
            'displayEmergencies' => $this->displayChildren($person, 'emergency'),
            'displayDependents' => $this->displayChildren($person, 'dependent'),
            'displayQualifications' => $this->displayChildren($person, 'qualification'),
            'displayExperiences' => $this->displayChildren($person, 'experience'),
            'maritalStatuses' => MaritalStatus::cases(),
            'genders' => Gender::cases(),
            'contactTypes' => ContactType::cases(),
            'provinces' => SriLankaGeo::provinces(),
            'districts' => SriLankaGeo::districts(),
            'electorateDistricts' => $this->province !== ''
                ? SriLankaGeo::districtsForProvince($this->province)
                : SriLankaGeo::districts(),
            'gnDivisionSuggestions' => GnDivision::namesForDistrictName($this->electorateDistrict),
            'relationships' => once(fn () => Relationship::activeNames()),
            'regions' => once(fn () => Region::activeNames()),
            'arriveWorkFromOptions' => ArriveWorkFrom::cases(),
            'canEdit' => auth()->user()->can('employee.update'),
        ];

        return view($this->profileSheet
            ? 'corehr::livewire.tabs.personal-profile-sheet'
            : 'corehr::livewire.tabs.personal', $data);
    }

    public function updatedNic(): void
    {
        $raw = trim($this->nic);
        if ($raw === '') {
            return;
        }

        try {
            $normalised = Nic::normalise($raw);
            $this->dateOfBirth = Nic::dateOfBirth($normalised)->toDateString();
            $this->gender = Nic::gender($normalised)->value;
            $this->resetErrorBag('nic');
        } catch (InvalidNic) {
            // Keep typed values; save() validates format.
        }
    }

    public function updatedProvince(): void
    {
        $allowed = SriLankaGeo::districtsForProvince($this->province);
        if ($this->electorateDistrict !== '' && ! in_array($this->electorateDistrict, $allowed, true)) {
            $this->electorateDistrict = '';
            $this->gnDivision = '';
        }
    }

    public function updatedElectorateDistrict(): void
    {
        $suggestions = GnDivision::namesForDistrictName($this->electorateDistrict);
        if ($this->gnDivision !== '' && $suggestions !== [] && ! in_array($this->gnDivision, $suggestions, true)) {
            $this->gnDivision = '';
        }
    }

    public function updatedFullName(): void
    {
        $this->nameWithInitials = $this->initialsFromFullName($this->fullName);
    }

    /** @return array{0: string, 1: string} */
    private function splitFullName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return ['', ''];
        }

        if (count($parts) === 1) {
            return [$parts[0], $parts[0]];
        }

        return [$parts[0], implode(' ', array_slice($parts, 1))];
    }

    private function initialsFromFullName(string $fullName): string
    {
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return '';
        }

        if (count($parts) === 1) {
            return $parts[0];
        }

        $last = array_pop($parts);
        $initials = [];
        foreach ($parts as $part) {
            $initials[] = mb_strtoupper(mb_substr($part, 0, 1)).'.';
        }

        return implode(' ', $initials).' '.$last;
    }
}
