<?php
// ShopLite v1.2 首页：装修积木渲染（render_home_blocks），支持草稿预览
// 控制器传参：blocksData（积木渲染数据 categories/collections/posts 等）、previewDraft（草稿预览标记）
$slBlocksData = (isset($blocksData) && is_array($blocksData)) ? $blocksData : [];
$slDraftBlocks = null;
if (isset($slBlocksData['blocks']) && is_array($slBlocksData['blocks'])) {
    $slDraftBlocks = $slBlocksData['blocks'];
    unset($slBlocksData['blocks']);
} elseif ($slBlocksData && array_keys($slBlocksData) === range(0, count($slBlocksData) - 1)) {
    $slDraftBlocks = $slBlocksData;
    $slBlocksData = [];
}
foreach (['categories', 'collections', 'posts', 'featured'] as $slKey) {
    if (!isset($slBlocksData[$slKey]) && isset($$slKey)) $slBlocksData[$slKey] = $$slKey;
}
$slPreviewDraft = !empty($previewDraft);
?>
<?php if ($slPreviewDraft): ?>
<div class="draft-preview-bar" role="status">Draft preview — you are viewing unpublished homepage blocks. <a href="<?= url('') ?>">View live homepage</a></div>
<?php endif; ?>
<?php
if ($slPreviewDraft) {
    if ($slDraftBlocks === null && function_exists('home_blocks')) {
        try { $slDraftBlocks = home_blocks('draft'); } catch (Throwable $slEx) { $slDraftBlocks = null; }
    }
    if (is_array($slDraftBlocks) && function_exists('render_block')) {
        foreach ($slDraftBlocks as $slBlock) {
            if (!empty($slBlock['hidden'])) continue;
            echo render_block($slBlock, $slBlocksData);
        }
    } elseif (function_exists('render_home_blocks')) {
        echo render_home_blocks($slBlocksData);
    }
} elseif (function_exists('render_home_blocks')) {
    echo render_home_blocks($slBlocksData);
}
?>
