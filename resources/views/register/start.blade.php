<x-main-layout title="Mitspielen in Drachenstein" css="register" :no-breadcrumbs="true">
    <p>Wie aber geht es nun vor sich, ein Leben im Kaiserreiche zu führen? Dazu bedarf es keiner sonderlich umfangreichen Vorbereitungen.</p>
    <p>Du bist schon erfahren in Forenrollenspielen? <a href="#registrierung">Dann spring hier zur Registrierung.</a></p>
    <p>Im Forenrollenspiel schilderst Du, was Dein Charakter tut, sagt und erlebt. Deine Mitspieler tun desgleichen aus der Sicht ihrer eigenen Charaktere. So entspinnt sich aus einzelnen Beiträgen eine gemeinsame Geschichte, deren Fortgang keiner der Beteiligten im Voraus kennen muss. Ihr braucht dazu nicht zur selben Zeit anwesend zu sein: Du schreibst, wann immer Du Muße dazu findest.</p>

    <h2>Der Anfang einer Geschichte</h2>
    <p>Nehmen wir an, Dein Charakter sei auf Reisen und suche in einer fremden Stadt nach einer Unterkunft. Du könntest etwa Folgendes schreiben:</p>
    <x-forum-post name="Die Reisende" initial="r" :heading-level="3">
        <div class="action post">Die Reisende stellt ihren Koffer vor dem Schanktisch ab.</div>
        <p>»Guten Abend! Habt Ihr wohl noch ein Zimmer für eine müde Wanderin?«</p>
    </x-forum-post>
    <x-forum-post name="Der Wirt" initial="w" :heading-level="3">
        <p>»Gewiss, sogar zwei. Von dem einen würde ich Euch allerdings abraten.«</p>
        <div class="action post">Er wirft einen prüfenden Blick zur Treppe.</div>
    </x-forum-post>
    <x-forum-post name="Die Reisende" initial="r" :heading-level="3" class="register-scene-choice">
        <fieldset class="register-scene-choices" aria-label="Wie antwortet die Reisende?">
            <input type="radio" name="scene_choice" id="scene-ask" value="ask" aria-controls="scene-reply-ask">
            <label class="button" for="scene-ask">»Warum ratet Ihr mir von dem Zimmer ab?«</label>
            <input type="radio" name="scene_choice" id="scene-price" value="price" aria-controls="scene-reply-price">
            <label class="button" for="scene-price">»Was kostet denn das andere Zimmer?«</label>
        </fieldset>
    </x-forum-post>
    @foreach ([
        'ask' => ['Der Wirt senkt die Stimme.', 'Seit drei Nächten klopft es dort von innen. Der Schlüssel liegt hier bei mir.'],
        'price' => ['Der Wirt zieht das Gästebuch heran.', 'Ein Silberstück; das Frühstück ist dabei.'],
    ] as $choice => [$action, $reply])
        <x-forum-post name="Der Wirt" initial="w" :heading-level="3" class="register-scene-reply" id="scene-reply-{{ $choice }}">
            <div class="action post">{{ $action }}</div>
            <p>»{{ $reply }}«</p>
            <div class="simoff post">
                <p>Ein paar Sätze genügen für einen Beitrag vollkommen. Wer sich gerne ausführlicher in Landschaften, Gedanken und Begebenheiten ergeht, dem steht freilich auch das offen.</p>
                <p>Dies hier ist übrigens eine SimOff-Anmerkung, also »außerhalb der Simulation« auf der Meta-Ebene.</p>
            </div>
        </x-forum-post>
    @endforeach

    <h2 id="registrierung">Die ersten Schritte</h2>
    <p>Zunächst benötigst Du ein kostenloses Benutzerkonto. Nach Bestätigung Deiner E-Mail-Adresse kannst Du Deinen Benutzernamen und Dein Passwort wählen und Deinen ersten Charakter erschaffen.</p>
    <form name="register" class="register-email" action="{{ route('register.validation') }}" method="post">
        @csrf
        <label for="registration-email">E-Mail-Adresse</label>
        <input id="registration-email" type="email" name="email" maxlength="80" autocomplete="email" placeholder="name@beispiel.de"
            value="{{ old('email', $pendingEmail) }}" required @error('email') aria-invalid="true" aria-describedby="registration-email-error" @enderror>
        <x-button type="submit" variant="primary">Bestätigungslink anfordern</x-button>
        @error('email') <span id="registration-email-error" class="notice notice_error">{{ $message }}</span> @enderror
    </form>
</x-main-layout>
