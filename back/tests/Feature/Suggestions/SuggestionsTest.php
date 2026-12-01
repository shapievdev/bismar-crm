<?php

declare(strict_types=1);

namespace Tests\Feature\Suggestions;

use App\Enums\Permission;
use App\Models\EmployeeSuggestion;
use App\Models\Message;
use App\Models\SuggestionAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\ActsAsSpaClient;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

final class SuggestionsTest extends TestCase
{
    use ActsAsSpaClient, MakesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Queue::fake();
    }

    public function test_employee_submits_long_text_and_image_and_network_retry_is_idempotent(): void
    {
        $author = User::factory()->create();
        $token = (string) Str::uuid();
        $body = str_repeat('Идея для команды. ', 1000);
        $payload = ['body' => $body, 'client_token' => $token, 'attachments' => [UploadedFile::fake()->image('идея.png', 100, 100)]];
        $response = $this->actingAs($author)->postJson(route('suggestions.store'), $payload)->assertCreated()
            ->assertJsonPath('data.body', trim($body))->assertJsonPath('data.status', 'new')->assertJsonCount(1, 'data.attachments');
        $this->assertDatabaseCount('employee_suggestions', 1);
        $this->assertCount(1, Storage::disk('s3')->allFiles());
        $this->postJson(route('suggestions.store'), $payload)->assertCreated()->assertJsonPath('data.id', $response->json('data.id'));
        $this->assertDatabaseCount('employee_suggestions', 1);
        $this->assertDatabaseCount('suggestion_attachments', 1);
        $this->assertCount(1, Storage::disk('s3')->allFiles());
        $this->assertStringContainsString('suggestions/', SuggestionAttachment::first()->path);
    }

    public function test_employee_only_reads_own_suggestions_and_cannot_access_inbox_or_review(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $row = $this->suggestion($owner);
        $this->actingAs($other)->getJson(route('suggestions.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('suggestions.show', $row))->assertForbidden();
        $this->getJson(route('suggestions.inbox'))->assertForbidden();
        $this->postJson(route('suggestions.review', $row), ['status' => 'accepted', 'reply' => 'Сам себе отвечу', 'client_token' => (string) Str::uuid()])->assertForbidden();
        $this->actingAs($owner)->getJson(route('suggestions.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.body')->assertJsonMissingPath('data.0.attachments');
        $this->getJson(route('suggestions.show', $row))->assertOk()->assertJsonPath('data.body', $row->body);
    }

    public function test_reviewer_replies_changes_status_and_notifies_author_once_with_a_link(): void
    {
        $row = $this->suggestion(User::factory()->create());
        $reviewer = $this->userWith(Permission::ReviewSuggestions);
        $payload = ['status' => 'accepted', 'reply' => 'Спасибо! Добавим место для хранения.', 'client_token' => (string) Str::uuid()];
        $this->actingAs($reviewer)->getJson(route('suggestions.inbox'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(route('suggestions.show', $row))->assertOk();
        $this->postJson(route('suggestions.review', $row), $payload)->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.replies.0.body', $payload['reply']);
        $this->assertDatabaseCount('suggestion_replies', 1);
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame('/suggestions/'.$row->id, Message::first()->about['url']);
        $this->postJson(route('suggestions.review', $row), $payload)->assertOk();
        $this->assertDatabaseCount('suggestion_replies', 1);
        $this->assertDatabaseCount('messages', 1);
        $this->actingAs($row->author)->getJson(route('suggestions.summary'))->assertOk()->assertJsonPath('data.unread_replies', 1)->assertJsonPath('data.new_suggestions', null);
        $this->getJson(route('suggestions.show', $row))->assertOk()->assertJsonPath('data.has_unread_reply', false);
        $this->getJson(route('suggestions.summary'))->assertOk()->assertJsonPath('data.unread_replies', 0);
    }

    public function test_status_updates_and_replies_in_same_second_are_not_lost(): void
    {
        $this->freezeTime();
        $row = $this->suggestion(User::factory()->create());
        $reviewer = $this->userWith(Permission::ReviewSuggestions);
        $payload = ['status' => 'reviewing', 'client_token' => (string) Str::uuid()];
        $this->actingAs($reviewer)->postJson(route('suggestions.review', $row), $payload)->assertOk()->assertJsonPath('data.replies.0.body', null);
        $this->postJson(route('suggestions.review', $row), $payload)->assertOk();
        $this->assertDatabaseCount('messages', 1);
        $this->actingAs($row->author)->getJson(route('suggestions.show', $row))->assertOk();
        $this->actingAs($reviewer)->postJson(route('suggestions.review', $row), ['status' => 'reviewing', 'reply' => 'Уточнили решение.', 'client_token' => (string) Str::uuid()])->assertOk();
        $this->assertDatabaseCount('messages', 2);
        $this->assertTrue($row->fresh()->hasUnreadReply());
    }

    public function test_empty_oversize_or_executable_content_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['body' => ''], ['body' => str_repeat('я', 50001)], ['attachments' => [UploadedFile::fake()->createWithContent('script.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]], ['attachments' => [UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]]] as $invalid) {
            $this->postJson(route('suggestions.store'), ['body' => 'Предлагаю улучшение', 'client_token' => (string) Str::uuid(), ...$invalid])->assertUnprocessable();
        }
        $this->assertDatabaseCount('employee_suggestions', 0);
        $this->assertCount(0, Storage::disk('s3')->allFiles());
    }

    public function test_multiple_attachments_are_saved_and_total_size_and_count_are_validated(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['body' => 'Материалы к предложению', 'client_token' => (string) Str::uuid()];
        $this->postJson(route('suggestions.store'), [...$payload, 'attachments' => array_map(fn () => UploadedFile::fake()->image('one.jpg'), range(1, 9))])->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->postJson(route('suggestions.store'), [...$payload, 'attachments' => array_map(fn () => UploadedFile::fake()->create('one.pdf', 10240, 'application/pdf'), range(1, 4))])->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->postJson(route('suggestions.store'), [...$payload, 'attachments' => [UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->createWithContent('notes.txt', 'Описание идеи')]])->assertCreated()->assertJsonCount(2, 'data.attachments');
    }

    public function test_failed_attachment_database_write_rolls_back_suggestion_and_cleans_storage(): void
    {
        Event::listen('eloquent.creating: '.SuggestionAttachment::class, fn () => throw new RuntimeException('Имитация сбоя записи'));
        $this->actingAs(User::factory()->create())->postJson(route('suggestions.store'), ['body' => 'Предложение', 'client_token' => (string) Str::uuid(), 'attachments' => [UploadedFile::fake()->image('one.jpg')]])->assertServerError();
        $this->assertDatabaseCount('employee_suggestions', 0);
        $this->assertCount(0, Storage::disk('s3')->allFiles());
    }

    public function test_guests_and_dismissed_people_cannot_submit_or_read(): void
    {
        $this->getJson(route('suggestions.index'))->assertUnauthorized();
        $this->postJson(route('suggestions.store'), [])->assertUnauthorized();
        $user = User::factory()->create(['dismissed_at' => now()]);
        $this->actingAs($user)->getJson(route('suggestions.index'))->assertUnauthorized();
    }

    public function test_inbox_supports_russian_search_and_status_filter_and_admin_access(): void
    {
        $author = User::factory()->create();
        $row = $this->suggestion($author);
        $row->update(['body' => 'Удобное РАСПИСАНИЕ смен', 'status' => 'accepted']);
        $this->suggestion(User::factory()->create());
        $this->actingAs($this->administrator())->getJson(route('suggestions.inbox', ['search' => 'расписание', 'status' => 'accepted']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $row->id);
        $this->getJson(route('suggestions.summary'))->assertOk()->assertJsonPath('data.new_suggestions', 1);
    }

    private function suggestion(User $author): EmployeeSuggestion
    {
        return EmployeeSuggestion::create(['author_id' => $author->id, 'body' => 'Предлагаю улучшить работу команды.', 'client_token' => (string) Str::uuid()]);
    }
}
