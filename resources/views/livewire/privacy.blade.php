<?php

use function Livewire\Volt\{state};

state([
    'name' => app(\App\Settings\RepresentativeSettings::class)->name,
    'email' => null,
    'address' => app(\App\Settings\RepresentativeSettings::class)->address,
]);

$revealEmail = function () {
    $this->email = app(\App\Settings\RepresentativeSettings::class)->email;
};

?>

<div>
    <h1 class="text-2xl font-semibold mb-4">Datenschutzerklärung</h1>
    <p class="mb-6 text-sm">Letzte Aktualisierung: 03.12.2025</p>

    <section class="mb-6">
        <p>
            Diese Website ist so gestaltet, dass sie nur die technisch unbedingt notwendigen
            Daten verarbeitet, die für die Bereitstellung der Website erforderlich sind.
            Eine darüber hinausgehende Verarbeitung personenbezogener Daten findet nicht statt.
        </p>
    </section>

    <section class="mb-6">
        <h2 class="text-xl font-semibold mb-2">1. Verarbeitete Daten</h2>
        <p>
            Beim Aufruf der Website werden technisch bedingt Daten übertragen (z.&nbsp;B. IP-Adresse).
            Diese Daten werden:
        </p>
        <ul class="list-disc list-inside mt-2">
            <li>nicht dauerhaft gespeichert,</li>
            <li>nicht ausgewertet und</li>
            <li>nicht zur Identifikation von Nutzerinnen oder Nutzern verwendet.</li>
        </ul>
        <p class="mt-3">
            Die Nutzung der Website erfolgt ansonsten ausschließlich über anonyme Codes,
            die keiner Person zugeordnet werden können.
        </p>
    </section>

    <section class="mb-6">
        <h2 class="text-xl font-semibold mb-2">2. Keine Server-Logs</h2>
        <p>
            Es werden keine Zugriffsprotokolle (Access Logs) gespeichert.
        </p>
        <p class="mt-2">
            Systembedingte Fehlerprotokolle, die kurzfristig entstehen können, werden:
        </p>
        <ul class="list-disc list-inside mt-2">
            <li>nur im Fehlerfall erzeugt,</li>
            <li>nicht zur Identifikation von Personen verwendet und</li>
            <li>nach kurzer Zeit automatisch gelöscht.</li>
        </ul>
    </section>

    <section class="mb-6">
        <h2 class="text-xl font-semibold mb-2">3. Cookies</h2>
        <p>
            Diese Website verwendet ein technisch notwendiges Session-Cookie, das für den
            Betrieb der Anwendung erforderlich ist. Darüber hinaus werden keine Tracking-Cookies
            und keine Cookies von Drittanbietern gesetzt.
        </p>
    </section>

    <section class="mb-6">
        <h2 class="text-xl font-semibold mb-2">4. Offline-Zuordnungen durch Schulen oder Organisationen</h2>
        <p>
            Falls eine Schule oder Organisation eine Zuordnung zwischen Codes und Personen führt,
            erfolgt dies ausschließlich offline. Diese Zuordnungen werden nicht über diese Website
            verarbeitet.
        </p>
        <p class="mt-2">
            Diese Website erhält, verarbeitet oder speichert keine Informationen, die eine Identifizierung
            einzelner Personen anhand der verwendeten Codes ermöglichen.
        </p>
    </section>

    <section class="mb-6">
        <h2 class="text-xl font-semibold mb-2">5. Kontakt</h2>
        <p>
            Bei Fragen zu dieser Website oder zum Datenschutz können Sie uns unter folgender Adresse
            kontaktieren:
        </p>
        <p class="mt-2 font-medium">
            {{ $name }}
            <br>
            @if ($this->email)
                <a class="underline" href="mailto:{{ $this->email }}">
                    {{ $this->email }}
                </a>
            @else
                <button type="button" wire:click="revealEmail" class="underline">
                    E-Mail-Adresse anzeigen
                </button>
            @endif
            <br>
            {{ $address }}
        </p>
    </section>
</div>
