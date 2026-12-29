/**
 * @file
 * Local Alpha engine. It never contacts a remote service.
 */

((window) => {
  window.visualizationsLifecycleEngines =
    window.visualizationsLifecycleEngines || {};
  window.visualizationsLifecycleEngines.alpha = {
    start(stage, reduced, counts) {
      const canvas = document.createElement('div');
      canvas.className = 'lifecycle-visualization__canvas';
      canvas.setAttribute('role', 'region');
      canvas.textContent = 'Alpha';
      stage.append(canvas);
      let frame;
      const tick = () => {
        frame = window.requestAnimationFrame(tick);
      };
      if (!reduced) {
        counts.frames += 1;
        tick();
      }
      return () => {
        if (frame) {
          window.cancelAnimationFrame(frame);
          counts.frames -= 1;
        }
        canvas.remove();
      };
    },
  };
})(window);
