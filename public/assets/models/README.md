# Maarto 3D Voice Assistant Character (VRoid Studio / VRM 1.0)

Place your custom exported VRoid Studio character here as:

```text
public/assets/models/maarto-assistant.vrm
```

It will be **automatically detected and loaded** by `character-3d-controller.js` using **Three.js `0.186.0`** and **`@pixiv/three-vrm` `3.6.1`**.

Alternatively, set a custom URL/path in `.env`:

```env
VOICE_ASSISTANT_VRM_URL=/assets/models/my-custom-avatar.vrm
```

### Recommended VRoid Studio Export Settings (for fast web/mobile loading)
- **Format:** VRM **1.0** (preferred; VRM 0.x is also supported backward-compatibly)
- **Polygons:** Aim for **< 25,000 triangles** (reduce hair/outfit detail in VRoid Optimizer)
- **Textures:** Atlas resolution **1024×1024** or **512×512** (target file size **< 8 MB**)
- **Expressions needed for full lip-sync & mood:** `blink`, `aa`, `ih`, `ou`, `ee`, `oh`, `happy`, `relaxed`, `surprised`, `sad` (standard VRoid Studio VRM 1.0 defaults include all of these!)
- **When no `.vrm` file is present:** Maarto automatically displays a lightweight procedural 3D companion in Three.js with blinking, gaze, head motion, mood states, and mouth lip-sync — and degrades cleanly to the SVG avatar if WebGL is unavailable.
