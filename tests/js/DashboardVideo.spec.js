import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Cookies from 'js-cookie';
import DashboardVideo from '../../resources/js/components/Dashboard/DashboardVideo.vue';

const chapters = [{ text: 'Home', at: 0 }, { text: 'Profile', at: 60 }, { text: 'The rest', at: 90 }];

async function player(props = {}) {
  const wrapper = mount(DashboardVideo, { props: { src: 'a.mp4', ...props }, global: { mocks: { $t: text => text } } });
  const video = wrapper.find('video');
  Object.defineProperty(video.element, 'duration', { value: 120 });
  await video.trigger('loadedmetadata');
  wrapper.vm.$refs.bar.getBoundingClientRect = () => ({ left: 100, width: 600 });
  return { wrapper, video: video.element };
}

describe('Tutorial video', () => {
  beforeEach(() => {
    Cookies.remove('dashboardvideospeed');
    window.HTMLMediaElement.prototype.play = vi.fn(() => Promise.resolve());
    window.HTMLMediaElement.prototype.pause = vi.fn();
  });

  it('has a piece of the bar per section, as long as the section is', async () => {
    const { wrapper } = await player({ chapters });
    expect(wrapper.findAll('[data-section]').map(s => s.element.style.flexGrow)).toEqual(['60', '30', '30']);
    await wrapper.setProps({ chapters: undefined });
    expect(wrapper.findAll('[data-section]')).toHaveLength(1);
  });

  it('goes to where the bar is clicked, and names the section there', async () => {
    const { wrapper, video } = await player({ chapters });
    await wrapper.find('[role=slider]').trigger('pointerdown', { clientX: 475 });
    expect(video.currentTime).toBe(75);
    expect(wrapper.find('[role=slider]').text()).toContain('Profile');
    expect(wrapper.findAll('[data-section] > span').map(s => s.element.style.width)).toEqual(['100%', '50%', '0%']);
  });

  it('plays at the speed picked, and the next video too', async () => {
    const { wrapper, video } = await player();
    await wrapper.find('[title="Playback speed"]').trigger('click');
    await wrapper.findAll('[aria-pressed]').find(b => b.text() === '4x').trigger('click');
    expect(video.playbackRate).toBe(4);
    expect((await player()).video.playbackRate).toBe(4);
  });

  it('skips 5 seconds with the arrows', async () => {
    const { wrapper, video } = await player();
    await wrapper.trigger('keydown', { key: 'ArrowRight' });
    expect(video.currentTime).toBe(5);
  });
});
