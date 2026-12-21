package iscp

import com.kms.katalon.core.model.FailureHandling
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.TestObject
import com.kms.katalon.core.webui.driver.DriverFactory
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
import internal.GlobalVariable
import org.openqa.selenium.By
import org.openqa.selenium.JavascriptExecutor
import org.openqa.selenium.WebDriverException
import org.openqa.selenium.support.ui.WebDriverWait

import java.time.Duration

import static com.kms.katalon.core.testobject.ObjectRepository.findTestObject

class Workspace {
    final String base = GlobalVariable.baseUrl.toString().replaceAll('/+$', '')
    final int timeout = 15

    void start() {
        assert (base ==~ /https?:\/\/[^\/\s]+/) && !base.contains('ISI-IP-SERVER-UJI') : 'Isi baseUrl profile dengan alamat server uji.'
        WebUI.openBrowser(base + '/__iscp-test')
        assert text('body').trim() == 'ISCP_AUTOMATED_TEST' : 'Gunakan Start-AutomatedTests.ps1 dan alamat server pengujian.'
    }

    TestObject css(String selector) {
        new TestObject(selector).addProperty('css', ConditionType.EQUALS, selector)
    }

    TestObject obj(String name) {
        findTestObject('Object Repository/Workspace/' + name)
    }

    void go(String path) {
        assert path.startsWith('/') && !path.startsWith('//') : 'Tautan di luar server uji.'
        WebUI.navigateToUrl(base + path)
        WebUI.waitForPageLoad(timeout)
    }

    String path() {
        new URI(WebUI.getUrl()).path
    }

    String text(String selector) {
        TestObject element = css(selector)
        assert WebUI.waitForElementVisible(element, timeout)
        WebUI.getText(element)
    }

    void includes(String selector, String value) {
        assert text(selector).contains(value) : 'Teks ' + value + ' tidak ditemukan pada ' + selector
    }

    Object js(String script, List args = []) {
        WebUI.executeJavaScript(script, args)
    }

    boolean exists(String selector) {
        !DriverFactory.getWebDriver().findElements(By.cssSelector(selector)).isEmpty()
    }

    int status(String path) {
        response(path)[0] as int
    }

    List response(String path) {
        assert path.startsWith('/') && !path.startsWith('//')
        js('''
            const request = new XMLHttpRequest();
            request.open('GET', arguments[0], false);
            request.send();
            return [request.status, request.responseText, request.getResponseHeader('Content-Type')];
        ''', [path]) as List
    }

    void login(String role) {
        go('/')
        if (exists('form[action$="/logout"]')) logout()
        go('/login')
        WebUI.selectOptionByValue(obj('peran-demo'), role, false)
        WebUI.click(obj('login-submit'))
        assert WebUI.waitForElementPresent(css('form[action$="/logout"]'), timeout)
    }

    void logout() {
        String navigation = markDocument()
        js('''
            const form = document.querySelector('form[action$="/logout"]');
            if (!form) throw new Error('Form logout tidak ditemukan.');
            setTimeout(() => form.requestSubmit(), 0);
        ''')
        waitForNewDocument(navigation)
        assert path() == '/login'
    }

    String option(String form, String name, String label = '') {
        js('''
            const field = document.querySelector(arguments[0]).elements.namedItem(arguments[1]);
            const option = [...field.options].find(item => item.value && !item.disabled && item.textContent.includes(arguments[2]));
            if (!option) throw new Error('Pilihan ' + arguments[1] + ' tidak ditemukan: ' + arguments[2]);
            return option.value;
        ''', [form, name, label]) as String
    }

    String link(String selector, String label = '') {
        String href = js('''
            const link = [...document.querySelectorAll(arguments[0])]
                .find(item => item.textContent.includes(arguments[1]));
            if (!link) throw new Error('Tautan tidak ditemukan: ' + arguments[1]);
            const url = new URL(link.href);
            if (url.origin !== location.origin) throw new Error('Tautan di luar server uji.');
            return url.pathname + url.search;
        ''', [selector, label]) as String
        href
    }

    Object value(String form, String name) {
        js('return document.querySelector(arguments[0]).elements.namedItem(arguments[1]).value;', [form, name])
    }

    void fill(String form, Map fields) {
        js('''
            const form = document.querySelector(arguments[0]);
            if (!form) throw new Error('Form tidak ditemukan: ' + arguments[0]);
            for (const [name, value] of Object.entries(arguments[1])) {
                const input = [...form.elements].find(element => element.name === name &&
                    (element.type !== 'radio' || element.value === String(value)));
                if (!input) throw new Error('Kolom tidak ditemukan: ' + name);
                if (input.type === 'radio' || input.type === 'checkbox') input.checked = Boolean(value);
                else input.value = String(value);
                input.dispatchEvent(new Event('input', {bubbles:true}));
                input.dispatchEvent(new Event('change', {bubbles:true}));
            }
        ''', [form, fields])
    }

    void reveal(String form) {
        js('''
            const form = document.querySelector(arguments[0]);
            if (!form) throw new Error('Form tidak ditemukan: ' + arguments[0]);
            for (let parent = form.parentElement; parent; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.open = true;
                if (parent.tagName === 'DIALOG' && !parent.open) {
                    document.querySelector('[data-dialog-open="' + parent.id + '"]').click();
                }
            }
        ''', [form])
    }

    void submit(String form, Map fields = [:], String intent = '', boolean invalid = false) {
        reveal(form)
        fill(form, fields)
        boolean confirmation = js('return document.querySelector(arguments[0]).hasAttribute("data-confirm");', [form]) as boolean
        boolean possible = js('''
            const form = document.querySelector(arguments[0]);
            form.noValidate = arguments[2];
            const button = [...form.querySelectorAll('button[type=submit], button:not([type])')]
                .find(button => !arguments[1] || button.value === arguments[1]);
            if (!button || button.disabled) return false;
            button.setAttribute('data-katalon-submit', '');
            return form.noValidate || form.reportValidity();
        ''', [form, intent, invalid]) as boolean
        assert possible : 'Form belum bisa dikirim: ' + form
        String navigation = markDocument()
        WebUI.click(css('[data-katalon-submit]'))
        if (confirmation) {
            assert WebUI.waitForAlert(timeout)
            WebUI.acceptAlert()
        }
        waitForNewDocument(navigation)
        WebUI.waitForPageLoad(timeout)
        if (!invalid && exists('[data-flash-error]')) {
            throw new AssertionError(WebUI.getText(css('[data-flash-error]')))
        }
    }

    private String markDocument() {
        String navigation = UUID.randomUUID().toString()
        js('document.documentElement.dataset.katalonNavigation = arguments[0];', [navigation])
        navigation
    }

    private void waitForNewDocument(String navigation) {
        new WebDriverWait(DriverFactory.getWebDriver(), Duration.ofSeconds(timeout)).until { driver ->
            try {
                ((JavascriptExecutor) driver).executeScript(
                    "return document.readyState === 'complete' && document.documentElement.dataset.katalonNavigation !== arguments[0];",
                    navigation
                ) == Boolean.TRUE
            } catch (WebDriverException failure) {
                String message = failure.message ?: ''
                if (['execution context was destroyed', 'target frame detached', 'document unloaded'].any { message.contains(it) }) {
                    return false
                }
                throw failure
            }
        }
    }

    void upload(String selector, File file) {
        assert file.isFile()
        WebUI.uploadFile(css(selector), file.canonicalPath)
    }

    void screenshotOnFailure() {
        WebUI.takeScreenshot(FailureHandling.OPTIONAL)
    }
}
