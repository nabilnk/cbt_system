<?php

namespace Tests\Support;

use App\Models\{School, User};
use App\Services\Exams\ResultPublicationService;
use Illuminate\Support\Facades\DB;

trait ResultPublicationCases
{
    private function publicationScope($a): array
    {
        return ['period' => $this->period->id, 'package' => $this->package->id, 'version' => $a->exam_version_id];
    }

    public function test_publication_requires_finished_cohort_and_existing_score(): void
    {
        [$s, $a] = $this->regularReady();
        $scope = $this->publicationScope($a);
        $this->actingAs($this->admin)->postJson(route('results.publication.preview'), $scope)->assertUnprocessable();
        $this->travelTo($s->ends_at);
        $this->postJson(route('results.publication.preview'), $scope)->assertUnprocessable();
        $this->assertDatabaseCount('exam_result_publications', 0);
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_publication_snapshot_and_idempotency(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->assertSame('created', $this->regularCalculate($a));
        $service = app(ResultPublicationService::class);
        $scope = $this->publicationScope($a);
        $p = $service->preview($this->admin, ...$scope);
        $this->assertSame(1, $p['count']);
        $data = $scope + ['fingerprint' => $p['fingerprint'], 'confirm' => 1];
        $this->actingAs($this->admin)->postJson(route('results.publication.publish'), $data)->assertRedirect();
        $this->postJson(route('results.publication.publish'), $data)->assertRedirect();
        $this->assertDatabaseCount('exam_result_publications', 1);
        $this->assertDatabaseCount('exam_published_results', 1);
        $this->assertDatabaseCount('exam_regular_scores', 1);
        $this->assertDatabaseHas('exam_published_results', ['exam_attempt_id' => $a->id, 'student_id' => $a->student_id, 'score' => 100]);
        $this->assertDatabaseHas('exam_result_publications', ['published_by' => $this->admin->id]);
        // Existing regularReady fixture sets show_result=0.
        $this->actingAs($this->student)->get(route('results.student.show', $a->id))->assertNotFound();
    }

    public function test_publication_rejects_wrong_confirmation_and_roles(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->regularCalculate($a);
        $scope = $this->publicationScope($a);
        $data = $scope + ['fingerprint' => str_repeat('0', 64), 'confirm' => 1];
        $this->actingAs($this->admin)->postJson(route('results.publication.publish'), $data)->assertUnprocessable();
        $this->actingAs($this->teacher)->postJson(route('results.publication.publish'), $data)->assertForbidden();
        $this->actingAs($this->student)->postJson(route('results.publication.publish'), $data)->assertForbidden();
        $this->assertDatabaseCount('exam_result_publications', 0);
        $this->assertDatabaseCount('exam_published_results', 0);
    }

    public function test_publication_cross_school_and_unpublished_access_denied(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->regularCalculate($a);
        $this->actingAs($this->student)->get(route('results.student.show', $a->id))->assertNotFound();
        $other = School::factory()->create();
        $admin = User::factory()->for($other)->admin()->create();
        $this->actingAs($admin)->postJson(route('results.publication.preview'), $this->publicationScope($a))->assertForbidden();
        config(['cbt.school_code' => $other->code]);
        $this->actingAs($admin)->postJson(route('results.publication.preview'), $this->publicationScope($a))->assertNotFound();
        config(['cbt.school_code' => $this->school->code]);
        $this->assertDatabaseCount('exam_result_publications', 0);
    }

    public function test_publication_interface_uses_scoped_named_options(): void
    {
        [$s, $a] = $this->regularReady();
        $scope = $this->publicationScope($a);
        $response = $this->actingAs($this->admin)->get(route('results.publication.form', $scope));
        $response->assertOk()->assertViewIs('results.publication')
            ->assertSee('Pilih ujian')->assertSee('Periksa kesiapan')->assertDontSee('ID Periode');
        $this->assertTrue(collect($response->viewData('options'))->contains(fn($r) =>
            (int) $r['period'] === (int) $scope['period'] && (int) $r['package'] === (int) $scope['package'] && (int) $r['version'] === (int) $scope['version']));
        $other = School::factory()->create();
        $admin = User::factory()->for($other)->admin()->create();
        $this->actingAs($admin)->getJson(route('results.publication.form', $scope))->assertForbidden();
        config(['cbt.school_code' => $other->code]);
        $foreign = $this->actingAs($admin)->get(route('results.publication.form', $scope));
        $foreign->assertOk()->assertDontSee('Periksa kesiapan');
        $this->assertSame([], $foreign->viewData('options'));
        config(['cbt.school_code' => $this->school->code]);
        $this->actingAs($this->teacher)->get(route('results.publication.form'))->assertForbidden();
        $this->actingAs($this->student)->get(route('results.publication.form'))->assertForbidden();
    }

    public function test_publication_hardening_route_roles_and_cache(): void
    {
        foreach (['results.publication.form', 'results.report', 'results.analysis'] as $name) {
            $this->actingAs($this->admin)->get(route($name))->assertOk();
            $response = $this->get(route($name));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->actingAs($this->teacher)->getJson(route($name))->assertForbidden();
            $this->actingAs($this->student)->getJson(route($name))->assertForbidden();
        }
        $this->actingAs($this->admin)->getJson(route('results.student.show', 1))->assertForbidden();
    }

    public function test_publication_hardening_rejects_stale_actor(): void
    {
        [$s, $a] = $this->regularReady();
        $scope = $this->publicationScope($a);
        $actor = $this->admin;
        User::query()->whereKey($actor->id)->update(['is_active' => false]);
        try {
            app(ResultPublicationService::class)->preview($actor, ...$scope);
            $this->fail('Stale actor was accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('exam_result_publications', 0);
    }

    public function test_student_result_portal_visible_only_after_publication(): void
    {
        [$s, $a] = $this->regularReady(showResult: true);
        $this->actingAs($this->student)->get(route('results.student.index'))
            ->assertOk()->assertSee('Hasil belum tersedia')
            ->assertDontSee(route('results.student.show', $a->id));
        $this->get(route('student.dashboard'))->assertOk()->assertSee('Hasil ujian belum tersedia');
        $this->getJson(route('student.dashboard'))->assertOk()->assertExactJson(['available'=>[]]);
        $this->get(route('results.student.show', $a->id))->assertNotFound();
        $this->travelTo($s->ends_at);
        $this->regularCalculate($a);
        $service = app(ResultPublicationService::class);
        $scope = $this->publicationScope($a);
        $preview = $service->preview($this->admin, ...$scope);
        $service->publish($this->admin, ...array_values($scope + ['fingerprint' => $preview['fingerprint']]));
        $response = $this->actingAs($this->student)->get(route('results.student.index'));
        $response->assertOk()->assertSee(route('results.student.show', $a->id));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->get(route('results.student.show', $a->id))->assertOk()->assertSee('100.00');
        $this->getJson(route('student.dashboard'))->assertOk()->assertExactJson(['available'=>[$a->id]]);
        $this->getJson(route('results.student.show', $a->id))->assertOk()->assertJsonPath('score','100.00');
        $other = $this->studentIn($this->classId);
        $this->actingAs($other)->get(route('results.student.index'))->assertOk()
            ->assertDontSee(route('results.student.show', $a->id));
        $this->get(route('results.student.show', $a->id))->assertNotFound();
        $this->getJson(route('student.dashboard'))->assertOk()->assertExactJson(['available'=>[]]);
        $this->getJson(route('results.student.show', $a->id))->assertNotFound();
        $this->actingAs($this->admin)->getJson(route('results.student.index'))->assertForbidden();
        $this->actingAs($this->teacher)->getJson(route('results.student.index'))->assertForbidden();
        $this->assertDatabaseCount('exam_result_publications', 1);
        $this->assertDatabaseCount('exam_published_results', 1);
    }

        public function test_f76_catalog_rejects_stale_admin(): void
    {
        $actor = $this->admin;
        User::query()->whereKey($actor->id)->update(['is_active' => false]);
        try {
            app(\App\Services\Exams\ResultScopeOptions::class)->forAdmin($actor);
            $this->fail('Stale administrator was accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

        public function test_f76_dashboard_navigation_by_role(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee(route('results.publication.form'))
            ->assertSee(route('admin.exam-cards.index'));
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))
            ->assertOk()->assertSee(route('teacher.questions.index'))
            ->assertSee(route('teacher.essay-grading.index'))
            ->assertDontSee(route('results.publication.form'));
        $this->actingAs($this->student)->get(route('student.dashboard'))
            ->assertOk()->assertSee('Sesi Ujian')
            ->assertDontSee(route('student.exam-cards.index'))
            ->assertDontSee(route('results.student.index'))
            ->assertDontSee(route('results.publication.form'));
    }

    public function test_f76_unavailable_student_result_has_safe_return(): void
    {
        [$s, $a] = $this->regularReady(showResult: true);
        $url = route('results.student.show', $a->id);
        $response = $this->actingAs($this->student)->get($url);
        $response->assertNotFound()->assertViewIs('results.student-unavailable')
            ->assertSee('Hasil belum tersedia')
            ->assertSee(route('student.dashboard'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->getJson($url)->assertNotFound();
        $this->actingAs($this->teacher)->getJson($url)->assertForbidden();
    }

    public function test_student_result_portal_respects_hidden_result(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->regularCalculate($a);
        $service = app(ResultPublicationService::class);
        $scope = $this->publicationScope($a);
        $preview = $service->preview($this->admin, ...$scope);
        $service->publish($this->admin, ...array_values($scope + ['fingerprint' => $preview['fingerprint']]));
        $this->actingAs($this->student)->get(route('results.student.index'))->assertOk()
            ->assertDontSee(route('results.student.show', $a->id));
        $this->get(route('results.student.show', $a->id))->assertNotFound();
    }
}
