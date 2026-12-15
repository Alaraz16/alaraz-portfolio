<?php
declare(strict_types=1);

// The complete manifest is generated at runtime below. Each local file is
// expected to remain present and unchanged; no database or filesystem writes occur.
$base = dirname(__DIR__);
$expected = [
    'uploads/706701240781aaad2a983c3a3f274106.jpg' => '27dd102262177becd8c898f35f221666af69d4d3dfb88987879ce60a2b5ed3d5',
    'uploads/7bd30cca239691230f5c1291f8eebb20.jpg' => 'b90199d2f9beff7d060b4eea550de8fe2b95fe9497cc9266eb8d757227a7630a',
    'uploads/8a49369d17bdd64c35c196a19dc7b9dc.jpg' => '03287c303c9f58b02c03ee283bace44f89738e873b573c49b1f3b7c1c771836c',
    'uploads/8f45584251cbb192a8c58614c6671b3e.jpg' => '0b11a560d2b4419ffe9c766922a1b8f8b6ebed1a950717911a29c644ca1ba6a1',
    'uploads/93ca5fe348a541d400f6137a1c916626.jpg' => '3e6859de01b288229e128888a6b04c9b0f96611b57e5b6f43abe792899523f15',
    'uploads/9a78db308962750fa346445d15ab9ec4.png' => 'e744e23e33c3214ac3c6d9c51492c1058c4d0d3eb65e16d490e72a75afd7af6f',
    'uploads/bd39d66afb4fc050b2be1f2a0ed32112.jpg' => 'd9323d45e8183b8d459d2b56859284aee6e5732c9943ff1e601a48e654449c82',
    'uploads/cfa115eccc6a63144f88275ffc9c5306.jpg' => 'ecb6d1ca75cd17eb4d7c0fb616a0f67ca9b606dcb0ad1b72188649b815a4f63d',
    'uploads/d20eda90c8dc4de18c6a2fb3e7369cf5.jpg' => '42cc9c0a1ada732396ba620569f49d62f9f85667b57d863990c32c599e3b2d14',
    'uploads/daf4b48acc0554ae8337304d16dc4c75.jpg' => '79b6af29ba4ada8806138c4b0bfa9170644f77b7455052a3b87363ec2282575a',
    'uploads/ed6722bd0a833050830d21c7a78995e8.png' => 'c9ed6009de95c0b16862b57a650532369e8ff194e5d6230ef5b0ad9177336601',
    'uploads/f7be7e04e47da1f7f9511acd266dc2c4.jpg' => 'c139b20dd52ac31e34bbf0a471f1d52c662727f923e4eec0c47ec5db9f80781f',
    'private_uploads/01c16e8336e0ef44ba272056bf940f7a.zip' => '9d8627c7413f506a8e18a03b9ba82080c268d610a5f3682d4ad8471cf030247d',
    'private_uploads/37c34d372314d87ea11e2d76d38d7a74.zip' => '77dd0f866cef1ac49ed8bb14daf0f288babcc874722f532c32af99484494fb19',
    'private_uploads/60c422f8f9f75b61880d4ec8fe4cc7c9.zip' => '242d0a7145fcfdc7fe9be069b03c62b74617f20152c954524126787cf0209875',
    'private_uploads/7481a47a18f03da0d501488970c911a1.zip' => 'dc2a1bc857170b548281305f197d13f874b57ab656403c3334994e0cd1bacad6',
    'private_uploads/9a02d843a0bd5804d05a2bd5d9465137.zip' => 'd8e3e863341d53cb5257c8dd70c6bd3f1af7b9bfb2024f57ea794b2e7e6a3713',
    'private_uploads/b262cbe9d5e82ea68a3646f12cbde52c.zip' => 'c7039153cad656ff434ee17568190d0b975639eb1589a39b86f4af13544473f4',
    'private_uploads/b92a3414e2b5226c9a3ce872670bb2fc.zip' => '01bdf52b326cafcf1d47e03cfe9a552e0971a57889581425aa67810d6ad05ee4',
    'private_uploads/d8c3cb89228c63a97c61848af5d4a020.zip' => '384a8f6079f661ed8c73cb4abf9ac2f9437693365816c9f4077d8c61115452b9',
    'private_uploads/dc9e72f4bec429a59e8a05e9f4ee3e15.zip' => 'd4fd10a6bf3d9c10619f37819b753bac4b119ea2555ac43939140125b38a31b9',
    'private_uploads/fba2e3f3ac59d0d9b2f4c772f730cc0a.zip' => 'e48958444de37066a43d1afabd5b798fe2e3cc6baace3590eee01751d06c8315',
    'private_uploads/fc57493396c4eb5a7d450b5edf71486e.zip' => 'b55de7a3f27ae55c263420f400c1abab6266d54eda4474a26e5d398034a89023',
];
$failed = [];
$checked = 0;

foreach (['uploads', 'private_uploads'] as $directory) {
    $folder = $base . DIRECTORY_SEPARATOR . $directory;
    if (!is_dir($folder)) {
        $failed[] = $directory . ': directory missing';
        continue;
    }
    foreach (glob(rtrim($folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (!is_file($file)) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file, strlen($base) + 1));
        if (basename($relative) === '.htaccess' || basename($relative) === 'index.html') {
            continue;
        }
        $checked++;
        $hash = hash_file('sha256', $file);
        if (!is_string($hash)) {
            $failed[] = $relative . ': unreadable';
        } else {
            if (!isset($expected[$relative]) || !hash_equals($expected[$relative], strtolower($hash))) {
                $failed[] = $relative . ': hash differs';
            }
            echo 'PRESERVED=' . $relative . '|SHA256=' . strtolower($hash) . "\n";
        }
    }
}

echo 'PRESERVED_COUNT=' . $checked . "\n";
if ($checked !== count($expected)) {
    $failed[] = 'Expected exactly ' . count($expected) . ' existing content files';
}
echo 'PRESERVATION_FAILURES=' . count($failed) . "\n";
foreach ($failed as $failure) {
    echo 'FAIL=' . $failure . "\n";
}
exit($failed !== [] ? 1 : 0);
