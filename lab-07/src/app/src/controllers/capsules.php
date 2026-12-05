<?php
// Pages for creating, viewing, downloading and deleting capsules.

// GET /
function capsules_index(): void
{
    $user = require_user();

    view('index', [
        'title' => 'My capsules',
        'nav' => 'home',
        'capsules' => capsules_for_user((int) $user['id']),
    ]);
}

// GET /capsules/new
function capsules_create(): void
{
    require_user();

    render_capsule_form([
        'title' => '',
        'message' => '',
        'open_at' => '',
        'recipient_email' => '',
        'is_public' => false,
    ], []);
}

// POST /capsules
function capsules_store(): void
{
    $user = require_user();

    [$data, $errors, $upload] = capsule_validate($_POST, $_FILES['attachment'] ?? null);
    if ($errors) {
        render_capsule_form($data, $errors, 422);
        return;
    }

    // 1. Save the attachment (if any).
    $data['file_path'] = null;
    $data['file_name'] = null;
    $data['file_mime'] = null;
    if ($upload !== null) {
        $data['file_path'] = storage_save($upload['file'], $upload['extension']);
        $data['file_name'] = mb_substr(basename($upload['file']['name']), 0, 255);
        $data['file_mime'] = $upload['mime'];
    }

    // 2. Insert the row.
    $data['user_id'] = (int) $user['id'];
    $capsule = capsule_create($data);

    $topicArn = config('CAPSULE_EVENTS_TOPIC_ARN');
    if ($topicArn === null) {
        $recipient = $capsule['recipient_email'] ?? $user['email'];
        $text = sprintf('Capsule "%s" was sealed for you until %s.', $capsule['title'], format_utc($capsule['open_at']));
        mail_send($capsule, $recipient, $text);
    } else {
        try {
            $client = new Aws\Sns\SnsClient([
                'region' => config('AWS_REGION', 'eu-central-1'),
                'retries' => 0,
                'http' => ['connect_timeout' => 1, 'timeout' => 2],
            ]);
            $id = (int) $capsule['id'];
            $client->publish([
                'TopicArn' => $topicArn,
                'Message' => json_encode([
                    'type' => 'capsule.sealed',
                    'event_id' => 'capsule.sealed:' . $id,
                    'capsule_id' => $id,
                ], JSON_THROW_ON_ERROR),
            ]);
        } catch (Aws\Exception\AwsException $error) {
            error_log(sprintf('Capsule %d event publish failed: %s', $capsule['id'], $error->getAwsErrorCode() ?? 'transport'));
            flash('error', 'Capsule sealed, but the notification could not be queued.');
            redirect('/capsules/' . $capsule['id']);
            return;
        }
    }

    flash('success', 'Capsule sealed.');
    redirect('/capsules/' . $capsule['id']);
}

function render_capsule_form(array $old, array $errors, int $status = 200): void
{
    view('create', [
        'title' => 'New capsule',
        'nav' => 'home',
        'old' => $old,
        'errors' => $errors,
        'maxUploadMb' => max_upload_mb(),
    ], $status);
}

// GET /capsules/{id}
function capsules_show(string $id): void
{
    $user = current_user();
    $capsule = find_visible_capsule($id, $user);
    $isOwner = capsule_is_owner($capsule, $user);
    $canTranslate = capsule_translation_allowed($capsule, $user);

    render_capsule_details($capsule, $isOwner, $canTranslate);
}

function capsule_translation_allowed(array $capsule, ?array $user): bool
{
    return config_bool('TRANSLATE_ENABLED') && auth_enabled() && $user !== null
        && $capsule['is_public'] && capsule_is_opened($capsule);
}

function capsule_translation_languages(): array
{
    return ['ro' => 'Romanian', 'ru' => 'Russian', 'en' => 'English'];
}

function capsules_translate(string $id): void
{
    $user = current_user();
    $capsule = find_visible_capsule($id, $user);
    if (!capsule_translation_allowed($capsule, $user)) {
        abort(404);
    }

    $languages = capsule_translation_languages();
    $source = $_POST['source'] ?? '';
    $target = $_POST['target'] ?? '';
    $message = (string) $capsule['message'];
    $translation = null;

    if (!is_string($source) || !is_string($target) || !isset($languages[$source], $languages[$target]) || $source === $target) {
        $error = 'Choose two different supported languages.';
    } elseif (strlen($message) > 10000 || trim($message) === '') {
        $error = 'This message cannot be translated because of its length.';
    } elseif (time() - (int) ($_SESSION['last_translation_at'] ?? 0) < 5) {
        $error = 'Wait a few seconds before requesting another translation.';
    } else {
        $_SESSION['last_translation_at'] = time();
        try {
            $client = new Aws\Translate\TranslateClient([
                'region' => config('TRANSLATE_REGION', config('AWS_REGION', 'eu-central-1')),
                'version' => '2017-07-01',
                'retries' => 0,
                'http' => ['connect_timeout' => 1, 'timeout' => 3],
            ]);
            $result = $client->translateText([
                'SourceLanguageCode' => $source,
                'TargetLanguageCode' => $target,
                'Text' => $message,
            ]);
            $translation = $result['TranslatedText'];
            $error = null;
        } catch (Aws\Exception\AwsException $exception) {
            error_log('TimeCapsule TranslateText failed: ' . ($exception->getAwsErrorCode() ?? 'transport'));
            $error = 'Translation is temporarily unavailable. The original is shown below.';
        }
    }

    render_capsule_details($capsule, capsule_is_owner($capsule, $user), true, $translation, $error);
}

function render_capsule_details(
    array $capsule,
    bool $isOwner,
    bool $canTranslate,
    ?string $translation = null,
    ?string $translationError = null
): void {
    view('show', [
        'title' => $capsule['title'],
        'nav' => $isOwner ? 'home' : 'wall',
        'capsule' => $capsule,
        'isOwner' => $isOwner,
        'canTranslate' => $canTranslate,
        'translation' => $translation,
        'translationError' => $translationError,
    ]);
}

// GET /capsules/{id}/file
// Files are never served directly by the web server: every download goes through this
// function, so the access rules below always apply.
function capsules_file(string $id): void
{
    $capsule = find_visible_capsule($id, current_user());

    if (!capsule_is_opened($capsule)) {
        abort(403); // only the owner gets here, and the capsule is still sealed
    }
    if ($capsule['file_path'] === null) {
        abort(404);
    }

    // Images are shown in the page; PDFs and ?download=1 are downloaded.
    $download = ($_GET['download'] ?? '') === '1' || !capsule_is_image($capsule);

    storage_stream(
        $capsule['file_path'],
        $capsule['file_mime'],
        $capsule['file_name'],
        $download ? 'attachment' : 'inline'
    );
}

// POST /capsules/{id}/delete
function capsules_delete(string $id): void
{
    $capsule = capsule_find((int) $id);
    if ($capsule === null || !capsule_is_owner($capsule, current_user())) {
        abort(404);
    }

    storage_delete($capsule['file_path']);
    capsule_delete((int) $capsule['id']); // notifications are deleted by ON DELETE CASCADE

    flash('success', 'Capsule deleted.');
    redirect('/');
}

// Load a capsule the current visitor may see. Otherwise 404, so that we do not even
// reveal that the capsule exists.
function find_visible_capsule(string $id, ?array $user): array
{
    $capsule = capsule_find((int) $id);
    if ($capsule === null || !capsule_can_view($capsule, $user)) {
        abort(404);
    }
    return $capsule;
}
