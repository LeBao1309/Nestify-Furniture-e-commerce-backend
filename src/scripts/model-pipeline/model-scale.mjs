#!/usr/bin/env node

import { NodeIO } from '@gltf-transform/core'
import { ALL_EXTENSIONS } from '@gltf-transform/extensions'
import { getBounds } from '@gltf-transform/functions'

const [, , command, input, outputOrFactor, maybeFactor] = process.argv
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS)

function fail(message) {
  process.stderr.write(`${message}\n`)
  process.exit(1)
}

function finitePositive(value) {
  return Number.isFinite(value) && value > 0
}

function measure(document) {
  if (document.getRoot().listMeshes().length === 0) fail('GLB contains no meshes.')
  const scenes = document.getRoot().listScenes()
  if (scenes.length === 0) fail('GLB contains no scenes.')

  const min = [Infinity, Infinity, Infinity]
  const max = [-Infinity, -Infinity, -Infinity]
  for (const scene of scenes) {
    const bounds = getBounds(scene)
    for (let axis = 0; axis < 3; axis += 1) {
      min[axis] = Math.min(min[axis], bounds.min[axis])
      max[axis] = Math.max(max[axis], bounds.max[axis])
    }
  }

  const size = { x: max[0] - min[0], y: max[1] - min[1], z: max[2] - min[2] }
  if (!finitePositive(size.x) || !finitePositive(size.y) || !finitePositive(size.z)) {
    fail('GLB bounding box is degenerate or non-finite.')
  }

  return size
}

if (!['measure', 'bake'].includes(command) || !input) {
  fail('Usage: model-scale.mjs measure input.glb | bake input.glb output.glb factor')
}

const document = await io.read(input)

if (command === 'measure') {
  process.stdout.write(`${JSON.stringify({ bounds: measure(document) })}\n`)
  process.exit(0)
}

const output = outputOrFactor
const factor = Number(maybeFactor)
if (!output || !finitePositive(factor)) fail('Bake requires an output path and positive factor.')

for (const scene of document.getRoot().listScenes()) {
  const roots = [...scene.listChildren()]
  const wrapper = document.createNode('NestifyRealWorldScale').setScale([factor, factor, factor])
  for (const root of roots) {
    scene.removeChild(root)
    wrapper.addChild(root)
  }
  scene.addChild(wrapper)
}

await io.write(output, document)
process.stdout.write(`${JSON.stringify({ bounds: measure(document) })}\n`)
