<?php
$dir = __DIR__;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));

$replacements = [
    '<aside class="w-64 bg-gray-800 border-r border-white/50 hidden md:flex flex-col min-h-0 overflow-hidden">' => '<aside class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 hidden md:flex flex-col min-h-0 overflow-hidden">',
    
    '<div class="p-6 border-b border-white/50">' => '<div class="p-6 border-b border-white/50">',
    
    '<p class="text-xs text-slate-500 mt-2">' => '<p class="text-xs text-slate-500 mt-2">',
    
    'class="block px-4 py-3 text-slate-500 hover:text-white hover:bg-gray-700 rounded-lg transition"' => 'class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition"',
    
    '<div class="p-4 border-t border-white/50">' => '<div class="p-4 border-t border-white/50">',
    
    '<div class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-2xl shadow-lg mb-8">' => '<div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl mb-8">',
    
    '<div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-lg overflow-hidden">' => '<div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">',
    
    '<header class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-b border-white/50 p-6 flex justify-between items-center">' => '<header class="bg-transparent z-10 relative p-6 flex justify-between items-center">',
    
    '<p class="text-slate-500 text-sm">' => '<p class="text-slate-500 text-sm">',
    
    '<tr class="bg-gray-900/50 text-slate-500 text-xs uppercase tracking-wider">' => '<tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">',
    
    '<tr class=\'hover:bg-gray-700/50 transition\'>' => '<tr class=\'hover:bg-white/80 transition\'>',
    
    '<td class=\'p-4 text-slate-500\'>' => '<td class=\'p-4 text-slate-500\'>',
    
    '<td class=\'p-4 font-bold text-white\'>' => '<td class=\'p-4 font-bold text-[#0a192f]\'>',
    
    '<td class=\'p-4 text-[#0a192f]\'>' => '<td class=\'p-4 text-slate-600\'>',
    
    'class="w-full bg-gray-900 border border-slate-200 rounded-lg p-3 text-white focus:border-blue-500 outline-none"' => 'class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none"',
    
    '<label class="block text-sm font-medium text-slate-500 mb-1">' => '<label class="block text-sm font-medium text-slate-500 mb-1">',
    
    'border-b border-white/50 pb-2' => 'border-b border-white/50 pb-2',
    
    'text-slate-500 text-sm mt-1' => 'text-slate-500 text-sm mt-1',
    
    'divide-y divide-white/50' => 'divide-y divide-white/50',
    
    'class=\'bg-gray-900 border border-slate-200 rounded-lg px-2 py-1.5 text-white text-sm focus:border-blue-500 outline-none min-w-[140px]\'' => 'class=\'bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-[#0a192f] text-sm focus:border-blue-500 outline-none min-w-[140px]\'',
    
    'colspan=\'5\' class=\'p-8 text-center text-slate-500\'' => 'colspan=\'5\' class=\'p-8 text-center text-slate-500\'',
    '<h1 class="text-2xl font-bold">' => '<h1 class="text-2xl font-bold text-[#0a192f]">',
    '<h2 class="text-lg font-bold">' => '<h2 class="text-lg font-bold text-[#0a192f]">'
];

$count = 0;
foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        if (strpos($file->getPathname(), 'php_replace.php') !== false) continue;
        
        $content = file_get_contents($file->getPathname());
        $original = $content;
        
        // Also fix background blob if missing or duplicated.
        // And fix body tag
        $content = str_replace(
            '<body class="text-white antialiased flex h-screen overflow-hidden">',
            '<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">'."\n    <!-- Decorative background blobs -->\n    <div class=\"fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0\"></div>\n    <div class=\"fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0\"></div>\n",
            $content
        );

        foreach ($replacements as $old => $new) {
            $content = str_replace($old, $new, $content);
        }
        
        if ($content !== $original) {
            file_put_contents($file->getPathname(), $content);
            $count++;
        }
    }
}
echo "Replaced in $count files.\n";
