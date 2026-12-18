<script setup>
import { computed } from 'vue';
import { VueFlow, Position } from '@vue-flow/core';
import '@vue-flow/core/dist/style.css';
import '@vue-flow/core/dist/theme-default.css';

const props = defineProps({ branches: Array, selected: Number });
const emit = defineEmits(['select']);
const columnSpacing = 172;
const rowSpacing = 88;
const nodeWidth = 150;
const nodeHeight = 72;
const viewport = { x: 18, y: 22, zoom: 0.8 };

const canvasSize = computed(() => {
    const lastColumn = Math.max(0, ...props.branches.map(branch => branch.steps?.length ?? 0));
    const lastRow = Math.max(0, props.branches.length - 1);

    return {
        width: `${Math.ceil((lastColumn * columnSpacing + nodeWidth) * viewport.zoom + 2 * viewport.x)}px`,
        height: `${Math.ceil((lastRow * rowSpacing + nodeHeight) * viewport.zoom + 2 * viewport.y)}px`,
    };
});

const graph = computed(() => {
    const nodes = [{
        id: 'reads',
        position: { x: 0, y: Math.max(0, props.branches.length - 1) * rowSpacing / 2 },
        label: 'Reads\nFASTQ input',
        sourcePosition: Position.Right,
        targetPosition: Position.Left,
        style: { background: '#1e2a4a', color: 'white', borderColor: '#1e2a4a' },
    }];
    const edges = [];

    props.branches.forEach((branch, row) => {
        const selected = branch.id === props.selected;
        let previous = 'reads';

        (branch.steps ?? []).forEach((step, column) => {
            const id = `b${branch.id}s${step.id}`;
            nodes.push({
                id,
                position: { x: (column + 1) * columnSpacing, y: row * rowSpacing },
                label: `${step.step?.name}\n${step.enabled ? step.tool?.name : 'Skipped'}`,
                sourcePosition: Position.Right,
                targetPosition: Position.Left,
                class: [selected ? 'selected-branch' : '', step.enabled ? '' : 'disabled-step'].join(' '),
                data: { branchId: branch.id },
            });
            edges.push({
                id: `e-${id}`,
                source: previous,
                target: id,
                style: { stroke: selected ? '#8397f9' : '#d5ddeb' },
            });
            previous = id;
        });
    });

    return { nodes, edges };
});
</script>
<template>
    <div class="flow-scroll overflow-x-auto rounded-b-xl" tabindex="0" role="region" aria-label="Diagram pipeline">
        <VueFlow
            class="mx-auto"
            :style="canvasSize"
            :nodes="graph.nodes"
            :edges="graph.edges"
            :default-viewport="viewport"
            :min-zoom="viewport.zoom"
            :max-zoom="viewport.zoom"
            :pan-on-drag="false"
            :pan-on-scroll="false"
            :pan-activation-key-code="null"
            :zoom-on-scroll="false"
            :zoom-on-pinch="false"
            :zoom-on-double-click="false"
            :zoom-activation-key-code="null"
            :prevent-scrolling="false"
            :nodes-draggable="false"
            :nodes-connectable="false"
            @mousedown.capture.middle.stop
            @node-click="({ node }) => node.data?.branchId && emit('select', node.data.branchId)"
        />
    </div>
</template>

<style scoped>
.flow-scroll {
    background-color: #fcfdff;
    background-image: radial-gradient(circle, #dbe1ed 0.7px, transparent 0.8px);
    background-size: 16px 16px;
}
</style>
