<div>
    {{-- Page Title --}}
    @section('title', __('titles.projects.settings.api') . ' | ' . $project->name)

    {{-- Breadcrumbs --}}
    <x-slot name="breadcrumbs">
        <x-breadcrumbs :items="[
            [
                'icon' => 'fi fi-rs-house-chimney',
                'url' => route('dashboard.render'),
                'label' => '',
            ],
            [
                'icon' => '',
                'url' => route('projects.render'),
                'label' => __('sidebar.projects.title'),
            ],
            [
                'icon' => '',
                'url' => route('projects.dashboard.render', ['uuid' => $project->uuid]),
                'label' => $project->name,
            ],
            [
                'icon' => '',
                'url' => route('projects.settings.general.render', ['uuid' => $project->uuid]),
                'label' => __('settings.titles.settings'),
            ],
            [
                'icon' => '',
                'url' => route('projects.settings.api.render', ['uuid' => $project->uuid]),
                'label' => __('settings.titles.api'),
            ]
        ]" />
    </x-slot>

    <div class="flex justify-center">
        <x-containers.main class="w-2/3">
            <x-navigation.tabs 
                :active="'api'"
                :tabs="[
                    [
                        'key' => 'general', 
                        'label' => __('settings.nav.general'), 
                        'href' => route('projects.settings.general.render', ['uuid' => $project->uuid])
                    ],
                    [
                        'key' => 'members', 
                        'label' => __('settings.nav.members'), 
                        'href' => route('projects.settings.members.render', ['uuid' => $project->uuid])
                    ],
                    [
                        'key' => 'columns',
                        'label' => __('settings.nav.columns'),
                        'href' => route('projects.settings.columns.render', ['uuid' => $project->uuid])
                    ],
                    [
                        'key' => 'api',
                        'label' => __('settings.nav.api'),
                        'href' => route('projects.settings.api.render', ['uuid' => $project->uuid])
                    ],
                    [
                        'key' => 'admin',
                        'label' => __('settings.nav.admin'),
                        'href' => route('projects.settings.admin.render', ['uuid' => $project->uuid]),
                        'disabled' => !$isProjectOwner && !$isAppAdmin
                    ],
                ]"
            />

            <div class="mt-8 mx-4">
                <x-project.settings-card
                    title="{{ __('settings.titles.new_api_token') }}"
                    description="{{ __('settings.descriptions.new_api_token') }}"
                >
                    <x-slot name="content">
                        <form wire:submit="generateApiToken" class="flex flex-col gap-y-4">
                            <x-forms.text-input
                                id="tokenName"
                                wire:model="tokenName"
                                label="{{ __('settings.labels.token_name') }}"
                                placeholder="{{ __('settings.placeholders.token_name') }}"
                                required
                            />
                            <x-forms.select
                                wire:model="expiresInDays"
                                width="w-full"
                                label="{{ __('settings.labels.expires') }}"
                                :options="[
                                    ['value' => '30', 'label' => __('settings.labels.days', ['days' => 30])],
                                    ['value' => '90', 'label' => __('settings.labels.days', ['days' => 90])],
                                    ['value' => '365', 'label' => __('settings.labels.days', ['days' => 365])],
                                    ['value' => 'never', 'label' => __('settings.labels.never')],
                                ]"
                                required
                            />
                            <fieldset class="flex flex-col gap-y-2">
                                <legend class="mb-2.5 text-sm font-medium text-black dark:text-white">{{ __('settings.labels.access') }}</legend>
                                <x-forms.checkbox id="ability-read" label="{{ __('settings.abilities.project:read') }}" checked disabled />
                                @foreach (\App\Models\PersonalAccessToken::WRITE_ABILITIES as $ability)
                                    <x-forms.checkbox
                                        id="ability-{{ $ability }}"
                                        value="{{ $ability }}"
                                        wire:model="writeAbilities"
                                        label="{{ __('settings.abilities.' . $ability) }}"
                                    />
                                @endforeach
                            </fieldset>
                            <div class="flex justify-end">
                                <x-buttons.primary-button type="submit">
                                    {{ __('settings.buttons.create_token') }}
                                </x-buttons.primary-button>
                            </div>
                        </form>
                    </x-slot>
                </x-project.settings-card>

                @if ($apiToken)
                    <div class="mt-4" x-data>
                        <p class="mb-2 text-sm text-black dark:text-white">{{ __('settings.messages.copy_token_now') }}</p>
                        <div class="flex gap-x-2">
                            <input
                                type="text"
                                readonly
                                x-ref="token"
                                value="{{ $apiToken }}"
                                aria-label="{{ __('settings.titles.new_api_token') }}"
                                class="block w-full rounded-base text-sm text-black bg-gray-100 px-3 py-2.5 border border-default-medium"
                            />
                            <x-buttons.primary-button x-on:click="$refs.token.select(); navigator.clipboard?.writeText($refs.token.value)">
                                {{ __('settings.buttons.copy') }}
                            </x-buttons.primary-button>
                        </div>
                    </div>
                @endif

                <div class="mt-8">
                    <x-tables.table-striped>
                        <x-slot name="headers">
                            <tr>
                                <x-tables.table-header>{{ __('settings.labels.token_name') }}</x-tables.table-header>
                                <x-tables.table-header>{{ __('settings.labels.access') }}</x-tables.table-header>
                                <x-tables.table-header>{{ __('settings.labels.created_by') }}</x-tables.table-header>
                                <x-tables.table-header>{{ __('settings.labels.last_used') }}</x-tables.table-header>
                                <x-tables.table-header>{{ __('settings.labels.expires') }}</x-tables.table-header>
                                <th></th>
                            </tr>
                        </x-slot>
                        <x-slot name="rows">
                            @forelse ($tokens as $token)
                                <x-tables.table-row wire:key="token-{{ $token->id }}">
                                    <x-tables.table-data>{{ $token->name }}</x-tables.table-data>
                                    <x-tables.table-data>
                                        @foreach ($token->abilities as $ability)
                                            <p>{{ __('settings.abilities.' . $ability) }}</p>
                                        @endforeach
                                    </x-tables.table-data>
                                    <x-tables.table-data>{{ $token->creator?->name ?? '-' }}</x-tables.table-data>
                                    <x-tables.table-data>{{ $token->last_used_at?->diffForHumans() ?? __('settings.labels.never') }}</x-tables.table-data>
                                    <x-tables.table-data>
                                        @if ($token->expires_at?->isPast())
                                            <span class="text-red-500">{{ __('settings.labels.expired') }}</span>
                                        @else
                                            {{ $token->expires_at?->format('Y-m-d') ?? __('settings.labels.never') }}
                                        @endif
                                    </x-tables.table-data>
                                    <x-tables.table-actions>
                                        <x-tables.danger-action wire:click="revokeToken({{ $token->id }})">
                                            {{ __('settings.buttons.revoke') }}
                                        </x-tables.danger-action>
                                    </x-tables.table-actions>
                                </x-tables.table-row>
                            @empty
                                <x-tables.table-row>
                                    <x-tables.empty-state :colspan="6">
                                        {{ __('settings.messages.no_api_tokens') }}
                                    </x-tables.empty-state>
                                </x-tables.table-row>
                            @endforelse
                        </x-slot>
                    </x-tables.table-striped>
                </div>
            </div>
        </x-containers.main>
    </div>

    {{-- Revoke Token Modal --}}
    <x-modals.modal wire:model="showRevokeTokenModal">
        <x-slot name="title">
            <p class="text-center">
                {{ __('settings.titles.revoke_api_token') }}
            </p>
        </x-slot>
        <x-slot name="content">
            <p class="text-center">
                {{ __('settings.messages.revoke_token_warning') }}
            </p>
            <p class="text-center text-red-500">
                {!! __('settings.messages.action_cannot_be_undone') !!}
            </p>
        </x-slot>
        <x-slot name="footer">
            <x-buttons.secondary-button wire:click="$set('showRevokeTokenModal', false)">
                {{ __('general.buttons.cancel') }}
            </x-buttons.secondary-button>
            <x-buttons.danger-button wire:click="confirmRevokeToken">
                {{ __('settings.buttons.revoke') }}
            </x-buttons.danger-button>
        </x-slot>
    </x-modals.modal>
</div>
