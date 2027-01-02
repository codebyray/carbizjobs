import './job-board';
import './weekly-pay';
import './skill-gap';
import './pricing-engagement';
import './portal-navigation';
import './portal-install';
import './portal-push';
import './announcements';
import './portal-live';
import './support';
import './contacts';
import './company-verification';
import './messages';
import './pipeline';
import './applicant-comparison';
import './interview-slot';
import './interview-answers';
import './resume-builder';
import './cover-letters';
import './application-readiness';
import './interview-draft';
import './application-workspace';
import './message-reports';
import './quality';
import './posting-guide';
import './screening-editor';
import './platform-analytics';
import './portfolio-activity';
import './profile-report';
import './platform-settings';
import './alert-preview';

function setupJobKit() {
    const kit = document.querySelector('[data-job-kit]');
    if (kit && !kit.dataset.ready) {
        kit.dataset.ready = 'true';
        import('./job-kit').then(({ initKit }) => initKit(kit));
    }
}
setupJobKit();
document.addEventListener('livewire:navigated', setupJobKit);
