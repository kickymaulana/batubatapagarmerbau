<?php

namespace Tests\Feature;

use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\Syarat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class WargaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_warga_can_register_and_receive_token(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Warga',
            'email' => 'warga@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'device_name' => 'android',
        ]);

        $response->assertCreated()->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);
    }

    public function test_warga_can_create_request_with_all_service_documents(): void
    {
        $user = User::factory()->create();
        $layanan = Layanan::create(['nama_layanan' => 'Kartu Keluarga']);
        $syarat = Syarat::create(['layanan_id' => $layanan->id, 'nama_syarat' => 'KTP']);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/permohonan', [
            'layanan_id' => $layanan->id,
            'syarat_files' => [$syarat->id => UploadedFile::fake()->image('ktp.jpg')],
        ]);

        $response->assertCreated()->assertJsonPath('status', 'pending');
        $this->assertDatabaseHas('permohonans', ['user_id' => $user->id, 'layanan_id' => $layanan->id]);
    }

    public function test_warga_cannot_view_another_users_request(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $layanan = Layanan::create(['nama_layanan' => 'Kartu Keluarga']);
        $permohonan = Permohonan::create([
            'user_id' => $owner->id,
            'layanan_id' => $layanan->id,
            'status' => 'pending',
        ]);

        $this->actingAs($otherUser, 'sanctum')
            ->getJson('/api/v1/permohonan/'.$permohonan->id)
            ->assertNotFound();
    }
}
