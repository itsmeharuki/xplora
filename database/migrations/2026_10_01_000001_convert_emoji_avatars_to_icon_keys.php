<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Legacy emoji avatars are replaced by icon keys (see config/xplora.php).
     * Known emoji are mapped to their closest icon; everything else resets so
     * the user can pick a new icon avatar.
     */
    public function up(): void
    {
        $map = [
            '🚀' => 'rocket',
            '⭐' => 'star',
            '🌟' => 'star',
            '⚡' => 'lightning',
            '🔥' => 'fire',
            '🎨' => 'palette',
            '🎵' => 'music-notes',
            '🎶' => 'music-notes',
            '🎮' => 'game-controller',
            '👑' => 'crown',
            '🤖' => 'robot',
            '👾' => 'alien',
            '👽' => 'alien',
            '🐱' => 'cat',
            '🐶' => 'dog',
            '🦋' => 'butterfly',
            '👻' => 'ghost',
            '🪐' => 'planet',
            '🏆' => 'trophy',
            '✨' => 'sparkle',
            '🧭' => 'compass',
            '🌿' => 'leaf',
            '☀' => 'sun',
            '🌞' => 'sun',
            '🌙' => 'moon',
            '🌛' => 'moon',
            '❤' => 'heart',
            '💗' => 'heart',
            '🗡' => 'sword',
            '🪄' => 'magic-wand',
        ];

        $avatars = DB::table('users')->select('id', 'avatar')->whereNotNull('avatar')->get();

        foreach ($avatars as $user) {
            // Ignore variation selectors (U+FE0F) so ☀ and ☀️ map the same way.
            $normalized = str_replace("\u{FE0F}", '', $user->avatar);

            DB::table('users')
                ->where('id', $user->id)
                ->update(['avatar' => $map[$normalized] ?? null]);
        }
    }

    /**
     * The original emoji values cannot be restored deterministically.
     */
    public function down(): void
    {
        //
    }
};
