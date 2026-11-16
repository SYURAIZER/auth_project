import sys
import json
import time
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.firefox.options import Options as FirefoxOptions
from selenium.webdriver.firefox.service import Service
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.support import expected_conditions as EC
import os

# === НАСТРОЙКИ ===
# Порт тестового сервера. Берётся из переменной окружения TEST_PORT,
# если она не задана — используется 8000.
TEST_PORT = os.environ.get('TEST_PORT', '8000')
BASE_URL = f"http://localhost:{TEST_PORT}"

def get_driver():
    options = FirefoxOptions()
    # options.add_argument("--headless") # 👈 РАСКОММЕНТИРУЕШЬ, КОГДА ВСЕ ЗАРАБОТАЕТ
    options.add_argument("--width=1280")
    options.add_argument("--height=720")
    
    geckodriver_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'geckodriver')
    service = Service(geckodriver_path)
    driver = webdriver.Firefox(service=service, options=options)
    driver.set_page_load_timeout(20) 
    return driver

def test_phpmyadmin(driver, login, password):
    try:
        driver.get("http://127.0.0.1/phpmyadmin/")
        WebDriverWait(driver, 10).until(EC.presence_of_element_located((By.ID, "input_username")))
        
        driver.find_element(By.ID, "input_username").clear()
        driver.find_element(By.ID, "input_username").send_keys(login)
        driver.find_element(By.ID, "input_password").clear()
        driver.find_element(By.ID, "input_password").send_keys(password)
        driver.find_element(By.ID, "input_go").click()
        
        try:
            WebDriverWait(driver, 3).until(EC.invisibility_of_element_located((By.ID, "input_username")))
            return "Успех (phpMyAdmin)"
        except:
            return "Ошибка (phpMyAdmin): Неверный логин или пароль"
    except Exception as e:
        return f"Ошибка (phpMyAdmin): Таймаут"

def test_custom_site(driver, login, password):
    try:
        driver.get(f"{BASE_URL}/login.php")
        WebDriverWait(driver, 10).until(EC.presence_of_element_located((By.NAME, "login")))
        
        driver.find_element(By.NAME, "login").clear()
        driver.find_element(By.NAME, "login").send_keys(login)
        driver.find_element(By.NAME, "password").clear()
        driver.find_element(By.NAME, "password").send_keys(password)
        
        driver.find_element(By.CSS_SELECTOR, "button[type='submit']").click()
        
        try:
            # Ждем перехода на dashboard.php (максимум 5 секунд)
            WebDriverWait(driver, 5).until(EC.url_contains("dashboard.php"))
            page_text = driver.page_source
            if "Системный администратор" in page_text: return "Успех (Сисадмин)"
            elif "Администратор" in page_text: return "Успех (Админ)"
            elif "Пользователь" in page_text: return "Успех (Пользователь)"
            elif "Гость" in page_text: return "Успех (Гость)"
            else: return "Успех (Роль не определена)"
        except:
            # ЕСЛИ НЕ ПЕРЕШЛИ НА ДАШБОРД, СМОТРИМ ТЕКСТ ОШИБКИ
            if "Пазл собран неверно" in driver.page_source:
                return "Ошибка (Сайт): Не пройдена капча"
            elif "Вы ввели неверный логин или пароль" in driver.page_source:
                return "Ошибка (Сайт): Неверный пароль"
            elif "заблокирован" in driver.page_source:
                return "Ошибка (Сайт): Аккаунт заблокирован"
            else:
                return "Ошибка (Сайт): Не удалось войти"
    except Exception as e:
        msg = str(e)
        if 'neterror' in msg or 'Reached error page' in msg or 'NS_ERROR' in msg:
            return f"Ошибка (Сайт): Сервер {BASE_URL} недоступен — запусти php -S localhost:8000"
        return f"Ошибка (Сайт): {type(e).__name__}: {msg[:80]}"

def main():
    input_file = sys.argv[1]
    output_file = sys.argv[2]
    
    with open(input_file, 'r', encoding='utf-8') as f:
        users = json.load(f)
    
    results = []
    driver = get_driver()
    
    try:
        for user in users:
            login = user.get('login', '')
            password = user.get('password', '')
            
                     # status_pma = test_phpmyadmin(driver, login, password) # Временно отключено
            status_pma = "Пропущено (тестируем только сайт)"
            status_site = test_custom_site(driver, login, password)
            
            results.append({
                "login": login,
                "password": password,
                "phpmyadmin_status": status_pma,
                "site_status": status_site
            })
    finally:
        driver.quit()
        
    with open(output_file, 'w', encoding='utf-8') as f:
        json.dump(results, f, ensure_ascii=False, indent=4)
    
    print("Done")

if __name__ == "__main__":
    main()